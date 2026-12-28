<?php

namespace Tests\Feature\Mail;

use App\Enums\ExamType;
use App\Enums\ReportCardState;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Mail\AdmissionDecisionMail;
use App\Mail\ReportCardReleasedMail;
use App\Models\Admission;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportPin;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\GradingScaleSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Admission-decision and report-card-release notification emails.
 * Never sends real email: Mail::fake() or a throwing facade mock.
 */
class AdmissionReportCardMailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolClass $admissionClass;
    private int $referenceSequence = 9100;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false,
        ]);
        $primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admissionClass = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $primary->id, 'section' => 'general',
        ]);

        SchoolInfo::set('school_name', 'Test Academy');
        $this->seed(GradingScaleSeeder::class);
    }

    private function makeAdmission(array $overrides = []): Admission
    {
        return Admission::create(array_merge([
            'reference_number'      => 'ADM-APP-'.now()->year.'-'.(++$this->referenceSequence),
            'first_name'            => 'Ada',
            'last_name'             => 'Okafor',
            'date_of_birth'         => '2012-04-10',
            'gender'                => 'female',
            'intended_class_id'     => $this->admissionClass->id,
            'guardian_name'         => 'Chika Okafor',
            'guardian_phone'        => '+2348012345678',
            'guardian_email'        => 'chika@example.com',
            'guardian_relationship' => 'Mother',
            'status'                => 'pending',
        ], $overrides));
    }

    /**
     * Build an exam session with one result per student, then generate
     * and lock their report cards ready to publish.
     *
     * @param  array<int, ?string>  $guardianEmails  one entry per student
     * @return array{session: ExamSession, students: Student[], cards: ReportCard[]}
     */
    private function makeLockedCards(array $guardianEmails): array
    {
        $class   = SchoolClass::factory()->create(['name' => 'JSS 1']);
        $subject = Subject::factory()->create(['max_mark' => 100, 'pass_mark' => 40]);
        $session = ExamSession::create([
            'name' => 'JSS1 First Term Exam 2025', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => true,
            'created_by' => $this->admin->id,
        ]);

        $students = [];
        foreach ($guardianEmails as $email) {
            $student = Student::factory()->create([
                'class_id' => $class->id, 'status' => 'active', 'guardian_email' => $email,
            ]);
            Result::create([
                'exam_session_id' => $session->id, 'student_id' => $student->id,
                'subject_id' => $subject->id, 'class_id' => $class->id,
                'score' => 78, 'grade' => 'B+', 'is_absent' => false,
                'entered_by' => $this->admin->id,
            ]);
            $students[] = $student;
        }

        $this->actingAs($this->admin)
            ->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id])
            ->assertRedirect();
        $this->actingAs($this->admin)
            ->post('/admin/report-cards/bulk-lock', ['session_id' => $session->id])
            ->assertRedirect();

        $cards = ReportCard::where('exam_session_id', $session->id)
            ->where('state', ReportCardState::Locked->value)->get()->all();
        $this->assertCount(count($guardianEmails), $cards);

        return ['session' => $session, 'students' => $students, 'cards' => $cards];
    }

    // ── Admission decisions ─────────────────────────────────────────────

    public function test_approve_sends_decision_email_to_guardian(): void
    {
        Mail::fake();
        $admission = $this->makeAdmission();

        $response = $this->actingAs($this->admin)
            ->post("/admin/admissions/{$admission->id}/decide", [
                'decision' => 'approve', 'notes' => 'Welcome aboard',
            ]);

        $admission->refresh();
        $this->assertSame('admitted', $admission->status);
        $response->assertRedirect(route('admin.students.show', $admission->student_id));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('Decision email sent to the guardian.', session('success'));

        $student = Student::findOrFail($admission->student_id);
        Mail::assertSent(AdmissionDecisionMail::class, function (AdmissionDecisionMail $mail) use ($admission, $student) {
            $html = $mail->render();

            return $mail->hasTo('chika@example.com')
                && $mail->decision === 'admitted'
                && $mail->admissionNumber === $student->admission_number
                && str_contains($html, 'Test Academy')
                && str_contains($html, 'Ada Okafor')
                && str_contains($html, $admission->reference_number)
                && str_contains($html, 'Primary 4')
                && str_contains($html, $student->admission_number)
                && str_contains($html, 'Welcome aboard')
                && str_contains($html, 'Next steps');
        });
    }

    public function test_reject_sends_decision_email_with_notes(): void
    {
        Mail::fake();
        $admission = $this->makeAdmission();

        $response = $this->actingAs($this->admin)
            ->from("/admin/admissions/{$admission->id}")
            ->post("/admin/admissions/{$admission->id}/decide", [
                'decision' => 'reject', 'notes' => 'Incomplete documents',
            ]);

        $this->assertSame('rejected', $admission->fresh()->status);
        $response->assertRedirect("/admin/admissions/{$admission->id}");
        $this->assertStringContainsString('Decision email sent to the guardian.', session('success'));

        Mail::assertSent(AdmissionDecisionMail::class, function (AdmissionDecisionMail $mail) use ($admission) {
            $html = $mail->render();

            return $mail->hasTo('chika@example.com')
                && $mail->decision === 'rejected'
                && $mail->admissionNumber === null
                && str_contains($html, 'Ada Okafor')
                && str_contains($html, $admission->reference_number)
                && str_contains($html, 'unable to offer a place')
                && str_contains($html, 'Incomplete documents');
        });
    }

    public function test_no_guardian_email_skips_silently_and_decision_still_succeeds(): void
    {
        Mail::fake();
        $admission = $this->makeAdmission(['guardian_email' => null]);

        $response = $this->actingAs($this->admin)
            ->post("/admin/admissions/{$admission->id}/decide", ['decision' => 'approve']);

        $admission->refresh();
        $this->assertSame('admitted', $admission->status);
        $this->assertNotNull($admission->student_id);
        $response->assertRedirect(route('admin.students.show', $admission->student_id));
        $this->assertStringContainsString('No decision email sent', session('success'));
        Mail::assertNothingSent();
    }

    public function test_admissions_toggle_off_skips_email(): void
    {
        Mail::fake();
        SchoolInfo::set('notify_admissions', '0');
        $admission = $this->makeAdmission();

        $this->actingAs($this->admin)
            ->post("/admin/admissions/{$admission->id}/decide", ['decision' => 'approve'])
            ->assertRedirect();

        $this->assertSame('admitted', $admission->fresh()->status);
        $this->assertStringContainsString('No decision email sent', session('success'));
        Mail::assertNothingSent();
    }

    public function test_mail_transport_failure_does_not_break_decision(): void
    {
        Mail::shouldReceive('to')->andThrow(new Exception('SMTP connection refused'));
        $admission = $this->makeAdmission();

        $response = $this->actingAs($this->admin)
            ->post("/admin/admissions/{$admission->id}/decide", ['decision' => 'approve']);

        $admission->refresh();
        $this->assertSame('admitted', $admission->status);
        $this->assertNotNull($admission->student_id);
        $response->assertRedirect(route('admin.students.show', $admission->student_id));
        $this->assertStringContainsString('Decision email could not be sent', session('success'));
    }

    // ── Report card releases ────────────────────────────────────────────

    public function test_publish_sends_release_email_without_pin_or_grades(): void
    {
        ['session' => $session, 'students' => [$student], 'cards' => [$card]]
            = $this->makeLockedCards(['parent@example.com']);

        ReportPin::create([
            'pin' => 'SECRET99', 'student_id' => $student->id,
            'exam_session_id' => $session->id, 'issued_by' => $this->admin->id,
            'is_revoked' => false,
        ]);

        Mail::fake();
        $response = $this->actingAs($this->admin)
            ->from('/admin/report-cards?session_id='.$session->id)
            ->post("/admin/report-cards/{$card->id}/publish");

        $response->assertRedirect();
        $this->assertSame(ReportCardState::Published, $card->fresh()->state);
        $this->assertStringContainsString('Report card published.', session('success'));
        $this->assertStringContainsString('1 sent, 0 skipped, 0 failed', session('success'));

        Mail::assertSent(ReportCardReleasedMail::class, function (ReportCardReleasedMail $mail) use ($student) {
            $html = $mail->render();

            return $mail->hasTo('parent@example.com')
                && str_contains($html, 'Test Academy')
                && str_contains($html, preg_replace('/\s+/', ' ', trim($student->full_name)))
                && str_contains($html, 'JSS 1')
                && str_contains($html, 'JSS1 First Term Exam 2025')
                && str_contains($html, route('portal.pin-entry'))
                && str_contains($html, route('auth.login'))
                && str_contains($html, 'PIN is not included in this email')
                && str_contains($html, 'contact the school office')
                && ! str_contains($html, 'SECRET99')
                && ! str_contains($html, 'A1');
        });
    }

    public function test_report_cards_toggle_off_skips_email_but_publishes(): void
    {
        ['cards' => [$card]] = $this->makeLockedCards(['parent@example.com']);
        SchoolInfo::set('notify_report_cards', '0');

        Mail::fake();
        $this->actingAs($this->admin)
            ->post("/admin/report-cards/{$card->id}/publish")
            ->assertRedirect();

        $this->assertSame(ReportCardState::Published, $card->fresh()->state);
        $this->assertStringContainsString('0 sent, 1 skipped, 0 failed', session('success'));
        Mail::assertNothingSent();
    }

    public function test_mail_transport_failure_does_not_break_publish(): void
    {
        ['cards' => [$card]] = $this->makeLockedCards(['parent@example.com']);

        Mail::shouldReceive('to')->andThrow(new Exception('SMTP connection refused'));

        $this->actingAs($this->admin)
            ->post("/admin/report-cards/{$card->id}/publish")
            ->assertRedirect();

        $this->assertSame(ReportCardState::Published, $card->fresh()->state);
        $this->assertStringContainsString('0 sent, 0 skipped, 1 failed', session('success'));
    }

    public function test_bulk_publish_emails_each_student_and_reports_counts(): void
    {
        ['session' => $session] = $this->makeLockedCards([
            'one@example.com', null, 'three@example.com',
        ]);

        Mail::fake();
        $this->actingAs($this->admin)
            ->post('/admin/report-cards/bulk-publish', ['session_id' => $session->id])
            ->assertRedirect();

        $this->assertSame(3, ReportCard::where('exam_session_id', $session->id)
            ->where('state', ReportCardState::Published->value)->count());
        $this->assertStringContainsString('3 report card(s) published.', session('success'));
        $this->assertStringContainsString('2 sent, 1 skipped, 0 failed', session('success'));

        Mail::assertSent(ReportCardReleasedMail::class, 2);
        Mail::assertSent(ReportCardReleasedMail::class,
            fn (ReportCardReleasedMail $mail) => $mail->hasTo('one@example.com'));
        Mail::assertSent(ReportCardReleasedMail::class,
            fn (ReportCardReleasedMail $mail) => $mail->hasTo('three@example.com'));
    }

    public function test_non_admin_cannot_publish(): void
    {
        ['cards' => [$card]] = $this->makeLockedCards(['parent@example.com']);
        $teacher = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true, 'force_password_change' => false,
        ]);

        Mail::fake();
        $this->actingAs($teacher)
            ->post("/admin/report-cards/{$card->id}/publish")
            ->assertForbidden();

        $this->assertSame(ReportCardState::Locked, $card->fresh()->state);
        Mail::assertNothingSent();
    }
}
