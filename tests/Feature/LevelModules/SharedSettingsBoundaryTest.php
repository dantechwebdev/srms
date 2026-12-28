<?php

namespace Tests\Feature\LevelModules;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\Document;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProviderCredential;
use App\Models\PublicApiKey;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\SharedSettingsAuditLog;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\DataExportService;
use App\Services\NotificationMailer;
use App\Services\SharedSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * Phase 2: shared installation-settings boundary + data-export scope.
 *
 * Primary is initialized first, so Primary administrators own shared
 * identity/branding/website/provider/mail settings; Secondary
 * administrators see them read-only (403 on writes) while keeping
 * their own module settings. Exports contain only the actor module's
 * records.
 */
class SharedSettingsBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private User $primaryAdmin;
    private User $secondaryAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = $this->level('primary', '2026-09-01 09:00:00');
        $this->secondary = $this->level('secondary', '2026-10-01 09:00:00');
        // Nursery exists but is not initialized.
        $this->level('nursery', null);

        $this->primaryAdmin = $this->admin($this->primary, 'primary-admin@example.test');
        $this->secondaryAdmin = $this->admin($this->secondary, 'secondary-admin@example.test');

        SchoolInfo::set('school_name', 'Sunrise School');
    }

    private function level(string $code, ?string $initializedAt): SchoolLevel
    {
        return SchoolLevel::updateOrCreate(
            ['code' => $code],
            [
                'name' => ucfirst($code),
                'is_active' => $initializedAt !== null,
                'initialized_at' => $initializedAt,
                'is_shared_identity_owner' => false,
            ],
        );
    }

    private function admin(SchoolLevel $level, string $email): User
    {
        return User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
            'email' => $email,
            'is_active' => true,
            'force_password_change' => false,
        ]);
    }

    // --- Ownership resolution -------------------------------------------

    public function test_first_initialized_module_owns_shared_settings(): void
    {
        $shared = app(SharedSettingsService::class);

        $this->assertSame($this->primary->id, $shared->ownerLevel()->id);
        $this->assertTrue($shared->canManage($this->primaryAdmin));
        $this->assertFalse($shared->canManage($this->secondaryAdmin));
    }

    public function test_ownership_tie_breaks_on_lowest_level_id(): void
    {
        $this->secondary->forceFill(['initialized_at' => $this->primary->initialized_at])->save();

        $owner = app(SharedSettingsService::class)->ownerLevel();
        $this->assertSame(min($this->primary->id, $this->secondary->id), $owner->id);
    }

    public function test_any_administrator_of_owning_module_can_manage_not_just_the_first_person(): void
    {
        $secondPrimaryAdmin = $this->admin($this->primary, 'primary-admin-2@example.test');

        $this->actingAs($secondPrimaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Sunrise Academy']])
            ->assertRedirect();

        $this->assertSame('Sunrise Academy', SchoolInfo::get('school_name'));
    }

    // --- Non-owner denied / owner allowed --------------------------------

    public function test_non_owner_module_admin_is_denied_shared_settings_changes(): void
    {
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Hijacked School']])
            ->assertForbidden();
        $this->assertSame('Sunrise School', SchoolInfo::get('school_name'));

        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/cms/school-info', ['settings' => ['school_name' => 'Hijacked School']])
            ->assertForbidden();
        $this->assertSame('Sunrise School', SchoolInfo::get('school_name'));
    }

    public function test_owner_module_admin_can_change_shared_settings_and_it_is_audited(): void
    {
        $this->actingAs($this->primaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Sunrise Academy']])
            ->assertRedirect();
        $this->assertSame('Sunrise Academy', SchoolInfo::get('school_name'));

        $log = SharedSettingsAuditLog::where('action', 'shared_settings.updated')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->primaryAdmin->id, $log->user_id);
        $this->assertSame($this->primary->id, $log->school_level_id);
        $this->assertContains('school_name', $log->details['keys']);
    }

    public function test_non_owner_is_denied_logo_website_provider_and_mail_test(): void
    {
        Storage::fake('local');
        Mail::fake();

        // Logo upload/remove
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->image('logo.png')])
            ->assertForbidden();
        $this->actingAs($this->secondaryAdmin)
            ->delete('/admin/settings/logo')
            ->assertForbidden();

        // Website content + public API keys
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/website', ['website_tagline' => 'Hijacked tagline'])
            ->assertForbidden();
        $this->assertNotSame('Hijacked tagline', SchoolInfo::get('website_tagline'));

        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/website/api-keys', ['label' => 'Hijack key'])
            ->assertForbidden();
        $this->assertSame(0, PublicApiKey::count());

        PublicApiKey::issue('Owner key', $this->primaryAdmin->id);
        $apiKey = PublicApiKey::firstOrFail();
        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/website/api-keys/{$apiKey->id}")
            ->assertForbidden();
        $this->assertTrue($apiKey->fresh()->isValid());

        // Provider toggle/credentials
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/provider/toggle', ['enabled' => true])
            ->assertForbidden();
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/provider/credentials', ['label' => 'Hijack', 'scopes' => ['health:read']])
            ->assertForbidden();
        $this->assertSame(0, ProviderCredential::count());

        ProviderCredential::issue('Owner credential', ['health:read'], $this->primaryAdmin->id);
        $credential = ProviderCredential::firstOrFail();
        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/provider/credentials/{$credential->id}")
            ->assertForbidden();
        $this->assertTrue($credential->fresh()->isValid());

        // Mail test (shared SMTP configuration)
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/mail-test', ['email' => 'someone@example.test'])
            ->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_owner_is_allowed_logo_website_provider_and_mail_test(): void
    {
        Storage::fake('local');
        Mail::fake();

        $this->actingAs($this->primaryAdmin)
            ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->image('logo.png')])
            ->assertRedirect();
        $this->assertNotEmpty(SchoolInfo::get('school_logo_path'));
        $this->actingAs($this->primaryAdmin)
            ->delete('/admin/settings/logo')
            ->assertRedirect();
        $this->assertEmpty(SchoolInfo::get('school_logo_path'));

        $this->actingAs($this->primaryAdmin)
            ->put('/admin/website', ['website_tagline' => 'Owner tagline'])
            ->assertRedirect();
        $this->assertSame('Owner tagline', SchoolInfo::get('website_tagline'));

        $this->actingAs($this->primaryAdmin)
            ->post('/admin/provider/credentials', ['label' => 'Support', 'scopes' => ['health:read']])
            ->assertRedirect();
        $this->assertSame(1, ProviderCredential::count());

        // Audit log records the issue without the plaintext token.
        $log = SharedSettingsAuditLog::where('action', 'provider_credential.issued')->firstOrFail();
        $this->assertSame('Support', $log->details['label']);
        $this->assertStringNotContainsString('nxr_', json_encode($log->details));

        $this->actingAs($this->primaryAdmin)
            ->post('/admin/mail-test', ['email' => 'someone@example.test'])
            ->assertRedirect();
        Mail::assertSentCount(1);
    }

    public function test_shared_pages_are_read_only_with_notice_for_non_owner(): void
    {
        foreach (['/admin/settings', '/admin/cms/school-info', '/admin/website', '/admin/provider'] as $url) {
            $this->actingAs($this->secondaryAdmin)->get($url)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('sharedSettings.can_manage', false)
                    ->where('sharedSettings.owner.code', 'primary')
                    ->where('sharedSettings.notice', fn ($notice) => is_string($notice)
                        && str_contains($notice, 'Primary')));
        }

        $this->actingAs($this->primaryAdmin)->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sharedSettings.can_manage', true));
    }

    public function test_legacy_school_wide_announcement_is_owner_managed_but_own_announcements_are_not(): void
    {
        $legacy = Announcement::create([
            'school_level_id' => null, 'title' => 'Legacy notice', 'body' => 'Body',
            'audience' => 'all', 'is_published' => true, 'created_by' => $this->primaryAdmin->id,
        ]);
        $own = Announcement::create([
            'school_level_id' => $this->secondary->id, 'title' => 'Secondary notice', 'body' => 'Body',
            'audience' => 'all', 'is_published' => true, 'created_by' => $this->secondaryAdmin->id,
        ]);

        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/cms/announcements/{$legacy->id}")
            ->assertForbidden();
        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/cms/announcements/{$own->id}")
            ->assertRedirect();
    }

    // --- Module-scoped settings stay with each module --------------------

    public function test_each_module_controls_its_own_notification_toggles(): void
    {
        // Non-owner turns off fee reminders for Secondary only, in the
        // same submission that posts unchanged shared values.
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/settings', ['settings' => [
                'school_name' => 'Sunrise School', // unchanged shared value
                'notify_fee_reminders' => '0',
            ]])
            ->assertRedirect();

        $this->assertSame('0', SchoolInfo::get('level_secondary_notify_fee_reminders'));
        $this->assertNotSame('0', SchoolInfo::get('notify_fee_reminders'));

        $mailer = app(NotificationMailer::class);
        $this->assertFalse($mailer->enabled('fee_reminders', $this->secondary->id));
        $this->assertTrue($mailer->enabled('fee_reminders', $this->primary->id));

        // Owner's toggle affects Primary only, not Secondary.
        $this->actingAs($this->primaryAdmin)
            ->put('/admin/settings', ['settings' => ['notify_admissions' => '0']])
            ->assertRedirect();
        $this->assertFalse($mailer->enabled('admissions', $this->primary->id));
        $this->assertTrue($mailer->enabled('admissions', $this->secondary->id));
    }

    public function test_module_scoped_keys_cannot_be_written_for_another_module(): void
    {
        SchoolInfo::set('level_primary_report_publication_enabled', '1');
        SchoolInfo::set('level_secondary_report_publication_enabled', '1');

        // Own module key: editable by its own administrator.
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/settings', ['settings' => ['level_secondary_report_publication_enabled' => '0']])
            ->assertRedirect();
        $this->assertSame('0', SchoolInfo::get('level_secondary_report_publication_enabled'));

        // Another module's key: refused, even for the shared owner.
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/settings', ['settings' => ['level_primary_report_publication_enabled' => '0']])
            ->assertForbidden();
        $this->actingAs($this->primaryAdmin)
            ->put('/admin/settings', ['settings' => ['level_secondary_report_publication_enabled' => '1']])
            ->assertForbidden();
        $this->assertSame('1', SchoolInfo::get('level_primary_report_publication_enabled'));
        $this->assertSame('0', SchoolInfo::get('level_secondary_report_publication_enabled'));
    }

    // --- Operator transfer ------------------------------------------------

    public function test_operator_can_transfer_shared_ownership_to_another_initialized_module(): void
    {
        $this->artisan('srms:transfer-shared-identity', ['level' => 'secondary'])
            ->assertExitCode(0);

        $shared = app(SharedSettingsService::class);
        $this->assertSame($this->secondary->id, $shared->ownerLevel()->id);
        $this->assertTrue($shared->canManage($this->secondaryAdmin));
        $this->assertFalse($shared->canManage($this->primaryAdmin));

        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Sunrise Academy']])
            ->assertRedirect();
        $this->actingAs($this->primaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Primary Again']])
            ->assertForbidden();

        $this->assertDatabaseHas('shared_settings_audit_logs', [
            'action' => 'shared_settings.updated',
        ]);
        $transfer = SharedSettingsAuditLog::where('action', 'shared_identity.ownership_transferred')->first();
        $this->assertNotNull($transfer);
        $this->assertSame('secondary', $transfer->details['to_level_code']);
    }

    public function test_transfer_to_uninitialized_module_is_refused(): void
    {
        $this->artisan('srms:transfer-shared-identity', ['level' => 'nursery'])
            ->assertExitCode(1);

        $this->assertSame($this->primary->id, app(SharedSettingsService::class)->ownerLevel()->id);
    }

    // --- Data export isolation --------------------------------------------

    public function test_module_export_contains_only_that_modules_records(): void
    {
        Storage::fake('local');
        $data = $this->seedTwoModules();

        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/data-export')
            ->assertSessionHasNoErrors();

        $zipFile = collect(Storage::disk('local')->files('exports'))
            ->first(fn ($f) => str_contains($f, 'level'.$this->secondary->id));
        $this->assertNotNull($zipFile, 'Secondary export ZIP was not generated');

        $files = $this->readZip(Storage::disk('local')->path($zipFile));
        $all = implode("\n", $files);

        // Own module present.
        $this->assertStringContainsString('SecondaryLearner', $files['students.json']);
        $this->assertStringContainsString('SecondaryTeacher', $files['teachers.json']);
        $this->assertStringContainsString('JSS Export Class', $files['classes.json']);
        $this->assertStringContainsString('secondary-admin@example.test', $files['users.json']);
        $this->assertStringContainsString('level_secondary_report_publication_enabled', $files['settings.json']);
        $this->assertStringContainsString('Secondary module only', $files['README.txt']);

        // Nothing from Primary, legacy-unassigned, or secrets.
        foreach ([
            'PrimaryLearner', 'PrimaryTeacher', 'Primary Export Class',
            'primary-admin@example.test', 'PrimaryGuardian', 'Primary Announcement',
            'Legacy Announcement', 'Primary Session', 'Primary Tuition',
            'INV-PRIMARY-1', 'Primary expense', 'primary-document.pdf',
            'level_primary_report_publication_enabled', 'do-not-export-this-secret',
            $this->primaryAdmin->password, $this->secondaryAdmin->password,
        ] as $needle) {
            $this->assertStringNotContainsString($needle, $all, "Export leaked: {$needle}");
        }

        // Shared guardian appears, but only with Secondary learner ids.
        $guardians = collect(json_decode($files['guardians.json'], true))->keyBy('last_name');
        $this->assertArrayHasKey('SharedGuardian', $guardians);
        $this->assertSame([$data['secondaryStudent']->id], $guardians['SharedGuardian']['student_ids']);
        $this->assertArrayNotHasKey('PrimaryGuardian', $guardians);

        // Relation-scoped tables carry only Secondary rows.
        $invoices = json_decode($files['invoices.json'], true);
        $this->assertSame(['INV-SECONDARY-1'], array_column($invoices, 'invoice_number'));
        $payments = json_decode($files['payments.json'], true);
        $this->assertSame(['PAY-SECONDARY-1'], array_column($payments, 'payment_reference'));
        $users = json_decode($files['users.json'], true);
        $this->assertNotEmpty($users);
        foreach ($users as $user) {
            $this->assertSame($this->secondary->id, $user['school_level_id']);
            $this->assertArrayNotHasKey('password', $user);
        }

        // Document files: only Secondary's file is bundled.
        $this->assertArrayHasKey('files/document_'.$data['secondaryDocument']->id.'.pdf', $files);
        $this->assertArrayNotHasKey('files/document_'.$data['primaryDocument']->id.'.pdf', $files);
    }

    public function test_export_listing_and_download_are_module_scoped(): void
    {
        Storage::fake('local');
        $this->seedTwoModules();

        // Primary (owner) generates its module export; provider path
        // generates an installation-wide export.
        $primaryZip = basename(app(DataExportService::class)->export($this->primary->id));
        $installationZip = basename(app(DataExportService::class)->export());

        // Secondary cannot download either, and does not see them listed.
        $this->actingAs($this->secondaryAdmin)
            ->get("/admin/data-export/{$primaryZip}/download")->assertNotFound();
        $this->actingAs($this->secondaryAdmin)
            ->get("/admin/data-export/{$installationZip}/download")->assertNotFound();
        $this->actingAs($this->secondaryAdmin)->get('/admin/data-export')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('files', []));

        // Owner module can download its own and the installation export,
        // but not Secondary's module export.
        $secondaryZip = basename(app(DataExportService::class)->export($this->secondary->id));
        $this->actingAs($this->primaryAdmin)
            ->get("/admin/data-export/{$primaryZip}/download")->assertOk();
        $this->actingAs($this->primaryAdmin)
            ->get("/admin/data-export/{$installationZip}/download")->assertOk();
        $this->actingAs($this->primaryAdmin)
            ->get("/admin/data-export/{$secondaryZip}/download")->assertNotFound();
        $this->actingAs($this->secondaryAdmin)
            ->get("/admin/data-export/{$secondaryZip}/download")->assertOk();
    }

    private function seedTwoModules(): array
    {
        $out = [];

        foreach ([
            'primary' => [$this->primary, $this->primaryAdmin, 'Primary', 'Primary Export Class', 'general'],
            'secondary' => [$this->secondary, $this->secondaryAdmin, 'Secondary', 'JSS Export Class', 'junior'],
        ] as $key => [$level, $admin, $label, $className, $section]) {
            $class = SchoolClass::factory()->create([
                'name' => $className, 'school_level_id' => $level->id, 'section' => $section,
            ]);
            $student = Student::factory()->create([
                'school_level_id' => $level->id, 'class_id' => $class->id,
                'first_name' => $label.'Learner', 'status' => 'active',
            ]);
            Teacher::factory()->create([
                'school_level_id' => $level->id, 'first_name' => $label.'Teacher',
            ]);
            Subject::factory()->create([
                'school_level_id' => $level->id, 'name' => $label.' Subject',
                'section' => $section,
            ]);
            $session = AcademicSession::create([
                'school_level_id' => $level->id, 'name' => $label.' Session',
                'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
            ]);
            $term = Term::create([
                'school_level_id' => $level->id, 'academic_session_id' => $session->id,
                'name' => $label.' Term', 'sequence' => 1, 'is_current' => true,
            ]);
            $category = FeeCategory::create([
                'school_level_id' => $level->id, 'name' => $label.' Tuition', 'is_active' => true,
            ]);
            FeeStructure::create([
                'fee_category_id' => $category->id, 'class_id' => $class->id,
                'term_id' => $term->id, 'amount' => 50000, 'is_mandatory' => true,
            ]);
            $invoice = Invoice::create([
                'invoice_number' => 'INV-'.strtoupper($key).'-1', 'student_id' => $student->id,
                'term_id' => $term->id, 'total_amount' => 50000, 'amount_paid' => 10000,
                'amount_waived' => 0, 'status' => 'partially_paid',
                'due_date' => today()->addDays(7), 'generated_by' => $admin->id,
            ]);
            Payment::create([
                'payment_reference' => 'PAY-'.strtoupper($key).'-1', 'invoice_id' => $invoice->id,
                'amount' => 10000, 'channel' => 'cash', 'paid_on' => today(),
                'recorded_by' => $admin->id,
            ]);
            $expenseCategory = ExpenseCategory::create([
                'school_level_id' => $level->id, 'name' => $label.' Operations', 'is_active' => true,
            ]);
            Expense::create([
                'school_level_id' => $level->id, 'expense_category_id' => $expenseCategory->id,
                'term_id' => $term->id, 'amount' => 5000,
                'description' => $label.' expense', 'incurred_on' => today(),
                'recorded_by' => $admin->id, 'status' => 'approved',
            ]);
            Announcement::create([
                'school_level_id' => $level->id, 'title' => $label.' Announcement',
                'body' => 'Body', 'audience' => 'all', 'is_published' => true,
                'created_by' => $admin->id,
            ]);
            $document = Document::factory()->create([
                'school_level_id' => $level->id,
                'original_filename' => $key.'-document.pdf',
                'file_path' => 'documents/'.$key.'-document.pdf',
                'uploaded_by' => $admin->id,
            ]);
            Storage::disk('local')->put($document->file_path, $label.' document body');

            $guardian = Guardian::create([
                'first_name' => $label, 'last_name' => $label.'Guardian',
                'phone' => '+2348000000000', 'email' => $key.'-guardian@example.test',
            ]);
            $guardian->students()->attach($student->id, ['relationship' => 'parent']);

            SchoolInfo::set('level_'.$level->code.'_report_publication_enabled', '1');

            $out[$key.'Student'] = $student;
            $out[$key.'Document'] = $document;
        }

        // Guardian shared by a learner in each module.
        $shared = Guardian::create([
            'first_name' => 'Shared', 'last_name' => 'SharedGuardian',
            'phone' => '+2348111111111', 'email' => 'shared-guardian@example.test',
        ]);
        $shared->students()->attach([
            $out['primaryStudent']->id => ['relationship' => 'parent'],
            $out['secondaryStudent']->id => ['relationship' => 'parent'],
        ]);

        // Legacy unassigned + secret-looking setting must not leak.
        Announcement::create([
            'school_level_id' => null, 'title' => 'Legacy Announcement', 'body' => 'Body',
            'audience' => 'all', 'is_published' => true, 'created_by' => $this->primaryAdmin->id,
        ]);
        SchoolInfo::set('smtp_password', 'do-not-export-this-secret');

        return $out;
    }

    /** @return array<string,string> */
    private function readZip(string $path): array
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $files[$name] = (string) $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }
}
