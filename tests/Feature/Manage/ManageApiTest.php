<?php

namespace Tests\Feature\Manage;

use App\Models\ManageAuditLog;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\LevelModuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Nexora Control Center signed management API (/manage/*).
 * Contract: docs/NEXORA-MANAGE-API.md.
 */
class ManageApiTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-manage-key-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config(['manage.api_key' => self::KEY]);
    }

    private function signed(string $method, string $path, array $body = [], array $overrides = [])
    {
        $content = $body === [] ? '' : json_encode($body);
        $timestamp = (string) ($overrides['timestamp'] ?? time());
        $nonce = $overrides['nonce'] ?? (string) Str::uuid();
        $signature = $overrides['signature'] ?? hash_hmac(
            'sha256',
            $timestamp.'.'.$nonce.'.'.strtoupper($method).'.'.$path.'.'.hash('sha256', $content),
            $overrides['key'] ?? self::KEY,
        );

        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_NEXORA_TIMESTAMP' => $timestamp,
            'HTTP_X_NEXORA_NONCE' => $nonce,
            'HTTP_X_NEXORA_SIGNATURE' => $signature,
        ];
        if (! ($overrides['omit_operator'] ?? false)) {
            $server['HTTP_X_NEXORA_OPERATOR'] = $overrides['operator'] ?? 'owner@nexora.test';
        }

        return $this->call($method, $path, [], [], [], $server, $content);
    }

    private function seedModule(string $code, string $email): array
    {
        $admin = app(LevelModuleService::class)->registerAdministrator(
            name: ucfirst($code).' Admin',
            email: $email,
            password: 'password123',
            levelCode: $code,
        );
        $level = SchoolLevel::where('code', $code)->firstOrFail();
        $class = SchoolClass::factory()->create(['school_level_id' => $level->id, 'name' => ucfirst($code).' 1']);
        $studentUser = User::factory()->student()->create(['school_level_id' => $level->id]);
        $student = Student::factory()->create([
            'school_level_id' => $level->id,
            'class_id' => $class->id,
            'user_id' => $studentUser->id,
            'first_name' => 'Secret'.ucfirst($code),
        ]);
        $teacher = Teacher::factory()->create(['school_level_id' => $level->id]);
        $subject = Subject::factory()->create(['school_level_id' => $level->id]);

        return compact('admin', 'level', 'class', 'student', 'studentUser', 'teacher', 'subject');
    }

    public function test_unsigned_and_bad_signature_requests_are_rejected(): void
    {
        $this->getJson('/manage/health')->assertStatus(401);
        $this->signed('GET', '/manage/health', [], ['key' => 'wrong-key'])->assertStatus(401)
            ->assertJsonPath('code', 'invalid_signature');
        $this->signed('GET', '/manage/health', [], ['omit_operator' => true])->assertStatus(400)
            ->assertJsonPath('code', 'operator_required');
    }

    public function test_unconfigured_key_fails_closed(): void
    {
        config(['manage.api_key' => null]);
        $this->signed('GET', '/manage/health')->assertStatus(503)
            ->assertJsonPath('code', 'manage_not_configured');
    }

    public function test_stale_timestamp_and_nonce_replay_are_rejected(): void
    {
        $this->signed('GET', '/manage/health', [], ['timestamp' => time() - 3600])
            ->assertStatus(401)->assertJsonPath('code', 'stale_timestamp');

        $nonce = (string) Str::uuid();
        $this->signed('GET', '/manage/health', [], ['nonce' => $nonce])->assertOk();
        $this->signed('GET', '/manage/health', [], ['nonce' => $nonce])
            ->assertStatus(401)->assertJsonPath('code', 'nonce_replay');
    }

    public function test_health_returns_roster_without_learner_or_teacher_data(): void
    {
        $primary = $this->seedModule('primary', 'primary@school.test');

        $response = $this->signed('GET', '/manage/health')->assertOk()
            ->assertJsonPath('app', 'srms')
            ->assertJsonPath('service_status', 'active')
            ->assertJsonPath('entitlements.plan', null);

        $modules = collect($response->json('modules'))->keyBy('level');
        $this->assertTrue($modules['primary']['initialized']);
        $this->assertSame(1, $modules['primary']['admin_count']);
        $this->assertFalse($modules['nursery']['initialized']);
        $this->assertFalse($modules['secondary']['initialized']);

        $admins = $response->json('admins');
        $this->assertCount(1, $admins);
        $this->assertSame($primary['admin']->id, $admins[0]['id']);
        $this->assertSame('primary', $admins[0]['level']);
        $this->assertFalse($admins[0]['bootstrap']);

        // No learner/teacher records anywhere in the payload.
        $this->assertStringNotContainsString('SecretPrimary', $response->getContent());
        $this->assertStringNotContainsString($primary['teacher']->email, $response->getContent());
    }

    public function test_bootstrap_issue_forces_and_shows_temp_password_once(): void
    {
        $this->seedModule('primary', 'primary@school.test');

        $response = $this->signed('POST', '/manage/admins/bootstrap', [
            'email' => 'new-admin@school.test', 'name' => 'New Admin',
        ])->assertCreated()->assertJsonPath('bootstrap', true);

        $user = User::where('email', 'new-admin@school.test')->firstOrFail();
        $this->assertTrue($user->isBootstrapAdministrator());
        $this->assertTrue(Hash::check($response->json('temp_password'), $user->password));
        $this->assertSame($user->login_id, $response->json('login_id'));

        // Duplicate email still refused.
        $this->signed('POST', '/manage/admins/bootstrap', ['email' => 'new-admin@school.test'])
            ->assertStatus(422);

        // Email/name optional: a credential is still issued.
        $this->signed('POST', '/manage/admins/bootstrap')->assertCreated()
            ->assertJsonStructure(['id', 'email', 'login_id', 'temp_password']);
    }

    public function test_reset_bootstrap_unassigns_level_and_rotates_password(): void
    {
        $primary = $this->seedModule('primary', 'primary@school.test');
        DB::table('sessions')->insert([
            'id' => 'sess-1', 'user_id' => $primary['admin']->id,
            'payload' => 'x', 'last_activity' => time(),
        ]);

        $response = $this->signed('POST', "/manage/admins/{$primary['admin']->id}/reset-bootstrap")
            ->assertOk()->assertJsonPath('bootstrap', true)->assertJsonPath('level', null);

        $admin = $primary['admin']->refresh();
        $this->assertTrue($admin->isBootstrapAdministrator());
        $this->assertTrue($admin->force_password_change);
        $this->assertTrue(Hash::check($response->json('temp_password'), $admin->password));
        $this->assertFalse(Hash::check('password123', $admin->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id]);

        $this->signed('POST', '/manage/admins/99999/reset-bootstrap')->assertStatus(404);
        $this->signed('POST', "/manage/admins/{$primary['studentUser']->id}/reset-bootstrap")->assertStatus(422);
    }

    public function test_delete_admin_safeguards(): void
    {
        $primary = $this->seedModule('primary', 'primary@school.test');

        // Last administrator of an initialized module: refused.
        $this->signed('DELETE', "/manage/admins/{$primary['admin']->id}")->assertStatus(422);
        $this->assertNotNull(User::find($primary['admin']->id));

        // With a second administrator present, deletion works and scrubs.
        $second = User::factory()->levelAdmin('primary')->create();
        DB::table('sessions')->insert([
            'id' => 'sess-2', 'user_id' => $second->id, 'payload' => 'x', 'last_activity' => time(),
        ]);
        $this->signed('DELETE', "/manage/admins/{$second->id}")->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertNull(User::find($second->id));
        $tombstone = User::withTrashed()->find($second->id);
        $this->assertStringEndsWith('@deleted.invalid', $tombstone->email);
        $this->assertNull($tombstone->login_id);
        $this->assertDatabaseMissing('sessions', ['user_id' => $second->id]);

        // Non-admin and missing accounts.
        $this->signed('DELETE', "/manage/admins/{$primary['studentUser']->id}")->assertStatus(422);
        $this->signed('DELETE', '/manage/admins/99999')->assertStatus(404);
    }

    public function test_module_reset_wipes_data_uninitializes_and_bootstraps_admins_only(): void
    {
        $primary = $this->seedModule('primary', 'primary@school.test');
        $secondary = $this->seedModule('secondary', 'secondary@school.test');
        $legacy = Student::factory()->create(['school_level_id' => null, 'class_id' => null]);
        SchoolInfo::set('level_primary_school_name', 'Primary School');
        SchoolInfo::set('legacy_shared_key', 'keep-me');

        $this->signed('POST', '/manage/modules/primary/reset')->assertOk()
            ->assertJsonPath('initialized', false)
            ->assertJsonPath('admins_affected', 1);

        // Primary data gone, module uninitialized, level row kept.
        $this->assertDatabaseMissing('students', ['id' => $primary['student']->id]);
        $this->assertDatabaseMissing('teachers', ['id' => $primary['teacher']->id]);
        $this->assertDatabaseMissing('school_classes', ['id' => $primary['class']->id]);
        $this->assertDatabaseMissing('subjects', ['id' => $primary['subject']->id]);
        $this->assertNull(User::find($primary['studentUser']->id));
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->assertFalse($level->isInitialized());
        $this->assertDatabaseMissing('school_info', ['key' => 'level_primary_school_name']);

        // Admin returned to bootstrap, password unchanged, forced change.
        $admin = $primary['admin']->refresh();
        $this->assertTrue($admin->isBootstrapAdministrator());
        $this->assertTrue($admin->force_password_change);
        $this->assertTrue(Hash::check('password123', $admin->password));

        // Other module and legacy/shared rows untouched.
        $this->assertDatabaseHas('students', ['id' => $secondary['student']->id]);
        $this->assertDatabaseHas('students', ['id' => $legacy->id]);
        $this->assertDatabaseHas('school_info', ['key' => 'legacy_shared_key']);
        $this->assertTrue(SchoolLevel::where('code', 'secondary')->firstOrFail()->isInitialized());
        $this->assertSame('secondary', $this->signed('GET', '/manage/health')->json('admins.1.level')
            ?? collect($this->signed('GET', '/manage/health')->json('admins'))->firstWhere('id', $secondary['admin']->id)['level']);
    }

    public function test_module_delete_also_deletes_admins_and_isolates_other_modules(): void
    {
        $primary = $this->seedModule('primary', 'primary@school.test');
        $secondary = $this->seedModule('secondary', 'secondary@school.test');

        $this->signed('DELETE', '/manage/modules/secondary')->assertOk()
            ->assertJsonPath('mode', 'delete')
            ->assertJsonPath('admins_affected', 1);

        $this->assertNull(User::find($secondary['admin']->id));
        $this->assertDatabaseMissing('students', ['id' => $secondary['student']->id]);
        $this->assertFalse(SchoolLevel::where('code', 'secondary')->firstOrFail()->isInitialized());

        $this->assertDatabaseHas('students', ['id' => $primary['student']->id]);
        $this->assertNotNull(User::find($primary['admin']->id));
        $this->assertTrue(SchoolLevel::where('code', 'primary')->firstOrFail()->isInitialized());

        $this->signed('DELETE', '/manage/modules/bogus')->assertStatus(422);
        // Uninitialized module delete is idempotent.
        $this->signed('DELETE', '/manage/modules/nursery')->assertOk();
    }

    public function test_service_status_and_entitlements_roundtrip(): void
    {
        $this->signed('PUT', '/manage/service-status', ['status' => 'grace'])
            ->assertOk()->assertJsonPath('service_status', 'grace');
        $this->signed('GET', '/manage/health')->assertJsonPath('service_status', 'grace');

        $this->signed('PUT', '/manage/service-status', ['status' => 'suspended', 'note' => 'Renewal overdue'])
            ->assertOk()->assertJsonPath('service_status', 'suspended');
        $this->signed('PUT', '/manage/service-status', ['status' => 'bogus'])->assertStatus(422);

        // Login page carries the suspended notice; data is untouched.
        $this->get('/login')->assertOk()->assertInertia(
            fn ($page) => $page->where('serviceStatus.status', 'suspended')
                ->where('serviceStatus.notice', true)
        );

        $this->signed('PUT', '/manage/entitlements', [
            'plan' => 'growth',
            'features' => ['sms' => true, 'max_learners' => 500],
        ])->assertOk()->assertJsonPath('entitlements.plan', 'growth')
            ->assertJsonPath('entitlements.features.sms', true);

        $this->signed('GET', '/manage/health')
            ->assertJsonPath('entitlements.plan', 'growth')
            ->assertJsonPath('entitlements.features.max_learners', 500);
    }

    public function test_every_action_is_audit_logged_with_operator(): void
    {
        $primary = $this->seedModule('primary', 'primary@school.test');

        $this->signed('GET', '/manage/health')->assertOk();
        $this->signed('PUT', '/manage/service-status', ['status' => 'renewal_due'])->assertOk();
        $this->signed('DELETE', "/manage/admins/{$primary['admin']->id}")->assertStatus(422);
        $this->signed('GET', '/manage/health', [], ['key' => 'wrong'])->assertStatus(401);

        $logs = ManageAuditLog::orderBy('id')->get();
        $this->assertTrue($logs->contains(fn ($log) => $log->action === 'health.read'
            && $log->result === 'success' && $log->operator === 'owner@nexora.test'));
        $this->assertTrue($logs->contains(fn ($log) => $log->action === 'service_status.set'
            && $log->result === 'success'));
        $this->assertTrue($logs->contains(fn ($log) => $log->action === 'admins.delete'
            && $log->result === 'rejected' && (string) $log->target_id === (string) $primary['admin']->id));
        $this->assertTrue($logs->contains(fn ($log) => $log->result === 'denied'));
    }
}
