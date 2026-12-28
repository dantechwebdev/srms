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
 * Module-owned settings + data-export scope (2026-12-28 correction).
 *
 * The module is selected at the administrator level and locked to
 * that account until deletion. Nothing is inherited: Primary and
 * Secondary administrators each manage ALL of their own module's
 * settings independently; neither sees or overwrites the other's.
 * Exports contain only the actor module's records.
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

    // --- Every module owns its own settings ------------------------------

    public function test_every_module_admin_can_manage_own_settings_no_inherited_owner(): void
    {
        $shared = app(SharedSettingsService::class);
        $this->assertTrue($shared->canManage($this->primaryAdmin));
        $this->assertTrue($shared->canManage($this->secondaryAdmin));
        $this->assertNull($shared->payload($this->secondaryAdmin)['notice']);
    }

    public function test_two_modules_edit_identity_independently(): void
    {
        $this->actingAs($this->primaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Primary Academy']])
            ->assertRedirect();
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Secondary College']])
            ->assertRedirect();
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/cms/school-info', ['settings' => ['school_motto' => 'Secondary motto']])
            ->assertRedirect();

        $settings = app(\App\Services\SettingsService::class);
        $this->assertSame('Primary Academy', $settings->get('school_name', null, $this->primary->id));
        $this->assertSame('Secondary College', $settings->get('school_name', null, $this->secondary->id));
        $this->assertSame('Secondary motto', $settings->get('school_motto', null, $this->secondary->id));
        $this->assertNotSame('Secondary motto', $settings->get('school_motto', null, $this->primary->id));
        // Legacy row untouched by module writes.
        $this->assertSame('Sunrise School', SchoolInfo::get('school_name'));

        $log = SharedSettingsAuditLog::where('action', 'module_settings.updated')
            ->where('school_level_id', $this->secondary->id)->first();
        $this->assertNotNull($log);
    }

    public function test_each_module_manages_own_logo_website_provider_and_mail_test(): void
    {
        Storage::fake('local');
        Mail::fake();

        foreach ([$this->primaryAdmin, $this->secondaryAdmin] as $admin) {
            $this->actingAs($admin)
                ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->image('logo.png')])
                ->assertRedirect();
        }
        $primaryLogo = SchoolInfo::get('level_primary_school_logo_path');
        $secondaryLogo = SchoolInfo::get('level_secondary_school_logo_path');
        $this->assertNotEmpty($primaryLogo);
        $this->assertNotEmpty($secondaryLogo);
        $this->assertNotSame($primaryLogo, $secondaryLogo);

        // Removing Secondary's logo leaves Primary's intact.
        $this->actingAs($this->secondaryAdmin)->delete('/admin/settings/logo')->assertRedirect();
        $this->assertEmpty(SchoolInfo::get('level_secondary_school_logo_path'));
        $this->assertSame($primaryLogo, SchoolInfo::get('level_primary_school_logo_path'));
        Storage::disk('local')->assertExists($primaryLogo);

        // Website content per module.
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/website', ['website_tagline' => 'Secondary tagline'])->assertRedirect();
        $this->assertSame('Secondary tagline', SchoolInfo::get('level_secondary_website_tagline'));
        $this->assertNotSame('Secondary tagline', SchoolInfo::get('level_primary_website_tagline'));

        // Public API keys per module; cross-module revoke is invisible.
        $this->actingAs($this->primaryAdmin)
            ->post('/admin/website/api-keys', ['label' => 'Primary key'])->assertRedirect();
        $apiKey = PublicApiKey::firstOrFail();
        $this->assertSame($this->primary->id, $apiKey->school_level_id);
        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/website/api-keys/{$apiKey->id}")->assertNotFound();
        $this->assertTrue($apiKey->fresh()->isValid());

        // Provider toggle + credentials per module.
        $this->actingAs($this->secondaryAdmin)
            ->put('/admin/provider/toggle', ['enabled' => true])->assertRedirect();
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/provider/credentials', ['label' => 'Secondary support', 'scopes' => ['health:read']])
            ->assertRedirect();
        $credential = ProviderCredential::firstOrFail();
        $this->assertSame($this->secondary->id, $credential->school_level_id);
        $this->actingAs($this->primaryAdmin)
            ->delete("/admin/provider/credentials/{$credential->id}")->assertNotFound();
        $this->assertTrue($credential->fresh()->isValid());
        $installations = app(\App\Services\Provider\InstallationService::class);
        $this->assertTrue($installations->isProviderIntegrationEnabled($this->secondary->id));
        $this->assertFalse($installations->isProviderIntegrationEnabled($this->primary->id));

        // Mail test: env-managed SMTP, any module admin may probe.
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/mail-test', ['email' => 'someone@example.test'])->assertRedirect();
        Mail::assertSentCount(1);
    }

    public function test_settings_pages_are_fully_editable_for_every_module(): void
    {
        foreach (['/admin/settings', '/admin/cms/school-info', '/admin/website', '/admin/provider'] as $url) {
            $this->actingAs($this->secondaryAdmin)->get($url)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('sharedSettings.can_manage', true)
                    ->where('sharedSettings.notice', null)
                    ->where('sharedSettings.owner.code', 'secondary'));
        }
    }

    public function test_migration_copies_shared_values_into_each_initialized_module(): void
    {
        SchoolInfo::set('school_name', 'Copied School');
        SchoolInfo::set('school_logo_path', 'school/logo.png');
        SchoolInfo::query()->whereIn('key', [
            'level_primary_school_name', 'level_secondary_school_name',
            'level_primary_school_logo_path', 'level_secondary_school_logo_path',
        ])->delete();

        $migration = require database_path('migrations/2026_12_28_000009_module_owned_settings.php');
        $migration->up();

        $this->assertSame('Copied School', SchoolInfo::get('level_primary_school_name'));
        $this->assertSame('Copied School', SchoolInfo::get('level_secondary_school_name'));
        $this->assertSame('school/logo.png', SchoolInfo::get('level_primary_school_logo_path'));
        $this->assertSame('school/logo.png', SchoolInfo::get('level_secondary_school_logo_path'));
        // Idempotent: a module's later divergence is never overwritten.
        SchoolInfo::set('level_primary_school_name', 'Diverged Primary');
        $migration->up();
        $this->assertSame('Diverged Primary', SchoolInfo::get('level_primary_school_name'));
    }

    public function test_legacy_announcement_cleanup_and_own_announcements(): void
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
            ->delete("/admin/cms/announcements/{$own->id}")->assertRedirect();
        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/cms/announcements/{$legacy->id}")->assertRedirect();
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

    public function test_transfer_command_is_deprecated_no_op(): void
    {
        $this->artisan('srms:transfer-shared-identity', ['level' => 'secondary'])
            ->assertExitCode(0);
        $this->assertTrue(app(SharedSettingsService::class)->canManage($this->primaryAdmin));
        $this->assertTrue(app(SharedSettingsService::class)->canManage($this->secondaryAdmin));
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

        // Primary generates its module export; provider path generates
        // an installation-wide export no module admin may download.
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

        // Primary can download its own, but neither Secondary's module
        // export nor the installation-wide export.
        $secondaryZip = basename(app(DataExportService::class)->export($this->secondary->id));
        $this->actingAs($this->primaryAdmin)
            ->get("/admin/data-export/{$primaryZip}/download")->assertOk();
        $this->actingAs($this->primaryAdmin)
            ->get("/admin/data-export/{$installationZip}/download")->assertNotFound();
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
