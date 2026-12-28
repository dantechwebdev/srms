<?php

namespace Tests\Feature\Mail;

use App\Enums\UserRole;
use App\Mail\FeeReminderMail;
use App\Models\AcademicSession;
use App\Models\Invoice;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\FeeReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Fee reminder emails: single + bulk admin actions, level-admin scoped
 * bulk, toggle, and failure isolation. Mail::fake / throwing mock only —
 * never real email.
 */
class FeeReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Term $term;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private SchoolClass $primaryClass;
    private SchoolClass $secondaryClass;
    private int $invoiceSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);

        $session = AcademicSession::create(['name' => '2025/2026', 'start_year' => 2025, 'end_year' => 2026, 'is_current' => true]);
        $this->term = Term::create(['academic_session_id' => $session->id, 'name' => 'First Term', 'sequence' => 1, 'is_current' => true]);

        $this->primaryClass = SchoolClass::factory()->create(['name' => 'Primary 4', 'school_level_id' => $this->primary->id]);
        $this->secondaryClass = SchoolClass::factory()->create(['name' => 'JSS 2', 'school_level_id' => $this->secondary->id]);
    }

    private function invoice(array $studentAttrs = [], array $invoiceAttrs = []): Invoice
    {
        $student = Student::factory()->create(array_merge([
            'class_id' => $this->primaryClass->id,
            'school_level_id' => $this->primary->id,
            'guardian_email' => 'guardian@example.com',
            'status' => 'active',
        ], $studentAttrs));

        return Invoice::create(array_merge([
            'invoice_number' => 'INV-'.(++$this->invoiceSeq),
            'student_id' => $student->id,
            'term_id' => $this->term->id,
            'total_amount' => 50000,
            'amount_paid' => 20000,
            'amount_waived' => 0,
            'status' => 'partially_paid',
            'due_date' => today()->addDays(7),
            'generated_by' => $this->admin->id,
        ], $invoiceAttrs));
    }

    public function test_single_reminder_sends_and_stamps_last_reminded_at(): void
    {
        Mail::fake();
        $invoice = $this->invoice();

        $this->actingAs($this->admin)
            ->from(route('admin.fees.invoices.show', $invoice))
            ->post(route('admin.fees.invoices.remind', $invoice))
            ->assertRedirect(route('admin.fees.invoices.show', $invoice))
            ->assertSessionHas('success');

        Mail::assertSent(FeeReminderMail::class, fn (FeeReminderMail $mail) => $mail->hasTo('guardian@example.com')
            && $mail->invoice->id === $invoice->id);
        $this->assertNotNull($invoice->fresh()->last_reminded_at);
    }

    public function test_paid_invoice_is_skipped(): void
    {
        Mail::fake();
        $invoice = $this->invoice([], ['status' => 'paid', 'amount_paid' => 50000]);

        $this->actingAs($this->admin)
            ->post(route('admin.fees.invoices.remind', $invoice))
            ->assertSessionHas('warning');

        Mail::assertNothingSent();
        $this->assertNull($invoice->fresh()->last_reminded_at);
    }

    public function test_no_contact_email_is_skipped(): void
    {
        Mail::fake();
        $invoice = $this->invoice(['guardian_email' => null, 'user_id' => null]);

        $result = app(FeeReminderService::class)->sendForInvoice($invoice);

        $this->assertSame('skipped', $result);
        Mail::assertNothingSent();
        $this->assertNull($invoice->fresh()->last_reminded_at);
    }

    public function test_toggle_off_skips_everything(): void
    {
        Mail::fake();
        SchoolInfo::set('notify_fee_reminders', '0');
        $invoice = $this->invoice();

        $this->actingAs($this->admin)
            ->post(route('admin.fees.invoices.remind-bulk'))
            ->assertSessionHas('warning', fn (string $msg) => str_contains($msg, '0 sent, 1 skipped'));

        Mail::assertNothingSent();
        $this->assertNull($invoice->fresh()->last_reminded_at);
    }

    public function test_bulk_counts_and_filters(): void
    {
        Mail::fake();
        $this->invoice();                                                   // sent
        $this->invoice(['guardian_email' => 'other@example.com']);          // sent
        $this->invoice(['guardian_email' => null, 'user_id' => null]);      // skipped: no email
        $this->invoice([], ['status' => 'paid', 'amount_paid' => 50000]);   // excluded: settled

        $otherTerm = Term::create([
            'academic_session_id' => $this->term->academic_session_id,
            'name' => 'Second Term', 'sequence' => 2,
        ]);
        $this->invoice([], ['term_id' => $otherTerm->id]);                  // excluded by term filter

        $this->actingAs($this->admin)
            ->post(route('admin.fees.invoices.remind-bulk'), ['term_id' => $this->term->id])
            ->assertSessionHas('success', fn (string $msg) => str_contains($msg, '2 sent, 1 skipped, 0 failed'));

        Mail::assertSentCount(2);
    }

    public function test_bulk_is_capped_per_run(): void
    {
        Mail::fake();
        for ($i = 0; $i < FeeReminderService::MAX_BULK + 5; $i++) {
            $this->invoice(['guardian_email' => "guardian{$i}@example.com"]);
        }

        $this->actingAs($this->admin)
            ->post(route('admin.fees.invoices.remind-bulk'))
            ->assertSessionHas('success', fn (string $msg) => str_contains($msg, FeeReminderService::MAX_BULK.' sent')
                && str_contains($msg, 'Capped at '.FeeReminderService::MAX_BULK));

        Mail::assertSentCount(FeeReminderService::MAX_BULK);
        $this->assertSame(5, Invoice::whereNull('last_reminded_at')->count());
    }

    public function test_level_admin_bulk_is_scoped_to_own_level(): void
    {
        Mail::fake();
        $levelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->primary->id,
        ]);
        $own = $this->invoice(['guardian_email' => 'primary@example.com']);
        $other = $this->invoice([
            'class_id' => $this->secondaryClass->id,
            'school_level_id' => $this->secondary->id,
            'guardian_email' => 'secondary@example.com',
        ]);

        $this->actingAs($levelAdmin)
            ->post(route('level-admin.fees.remind-bulk'))
            ->assertSessionHas('success', fn (string $msg) => str_contains($msg, '1 sent, 0 skipped, 0 failed'));

        Mail::assertSent(FeeReminderMail::class, fn (FeeReminderMail $mail) => $mail->hasTo('primary@example.com'));
        Mail::assertNotSent(FeeReminderMail::class, fn (FeeReminderMail $mail) => $mail->hasTo('secondary@example.com'));
        $this->assertNotNull($own->fresh()->last_reminded_at);
        $this->assertNull($other->fresh()->last_reminded_at);
    }

    public function test_level_admin_cross_level_class_filter_is_not_found(): void
    {
        Mail::fake();
        $levelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->primary->id,
        ]);
        $this->invoice();

        $this->actingAs($levelAdmin)
            ->post(route('level-admin.fees.remind-bulk'), ['class_id' => $this->secondaryClass->id])
            ->assertSessionHasErrors('class_id');

        Mail::assertNothingSent();
    }

    public function test_teacher_and_guest_are_denied(): void
    {
        Mail::fake();
        $invoice = $this->invoice();
        $teacher = User::factory()->teacher()->create();

        $this->actingAs($teacher)->post(route('admin.fees.invoices.remind', $invoice))->assertForbidden();
        $this->actingAs($teacher)->post(route('admin.fees.invoices.remind-bulk'))->assertForbidden();
        $this->actingAs($teacher)->post(route('level-admin.fees.remind-bulk'))->assertForbidden();

        auth()->logout();
        $this->post(route('admin.fees.invoices.remind-bulk'))->assertRedirect(route('auth.login'));
        $this->post(route('level-admin.fees.remind-bulk'))->assertRedirect(route('auth.login'));

        Mail::assertNothingSent();
    }

    public function test_mail_failure_is_isolated_and_summarised(): void
    {
        $this->invoice();
        $this->invoice(['guardian_email' => 'other@example.com']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP connection refused'));

        $this->actingAs($this->admin)
            ->post(route('admin.fees.invoices.remind-bulk'))
            ->assertSessionHas('warning', fn (string $msg) => str_contains($msg, '0 sent, 0 skipped, 2 failed'));

        $this->assertSame(0, Invoice::whereNotNull('last_reminded_at')->count());
    }

    public function test_overdue_mail_content(): void
    {
        SchoolInfo::set('school_name', 'Sunrise Academy');
        SchoolInfo::set('school_phone', '+234 800 000 0000');
        SchoolInfo::set('school_email', 'office@sunrise.example');
        $invoice = $this->invoice(
            ['first_name' => 'Ada', 'last_name' => 'Lovelace'],
            ['due_date' => today()->subDays(3), 'status' => 'overdue'],
        );

        $mail = new FeeReminderMail($invoice, ['schoolName' => 'Sunrise Academy', 'logoUrl' => null], '+234 800 000 0000', 'office@sunrise.example');

        $this->assertTrue($mail->overdue);
        $this->assertStringContainsString('Overdue fees', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertStringContainsString('Ada Lovelace', $html);
        $this->assertStringContainsString($invoice->invoice_number, $html);
        $this->assertStringContainsString('First Term', $html);
        $this->assertStringContainsString('₦50,000.00', $html);
        $this->assertStringContainsString('₦30,000.00', $html); // balance
        $this->assertStringContainsString('overdue', $html);
        $this->assertStringContainsString('+234 800 000 0000', $html);
    }
}
