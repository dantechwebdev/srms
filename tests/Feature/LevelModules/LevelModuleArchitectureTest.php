<?php

namespace Tests\Feature\LevelModules;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\LevelModuleService;
use App\Services\TeacherEligibilityService;
use App\Support\LevelModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * One administrator registration = exactly one school-level module.
 * Covers the 13 required proofs from the architecture correction.
 */
class LevelModuleArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $level, string $email): User
    {
        return app(LevelModuleService::class)->registerAdministrator(
            name: ucfirst($level).' Admin',
            email: $email,
            password: 'password123',
            levelCode: $level,
            schoolName: 'Sunrise School',
        );
    }

    private function level(string $code): SchoolLevel
    {
        return SchoolLevel::where('code', $code)->firstOrFail();
    }

    // 1 + 4: one registration initializes only one level; admin routed there.
    public function test_registration_initializes_exactly_one_level_and_routes_admin_to_it(): void
    {
        $response = $this->post('/register', [
            'school_name' => 'Sunrise School',
            'name' => 'Primary Admin',
            'email' => 'primary@sunrise.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'level_code' => 'primary',
        ]);

        $response->assertRedirect('/level-admin/setup');
        $this->assertAuthenticated();

        $primary = $this->level('primary');
        $this->assertNotNull($primary->initialized_at);
        $this->assertTrue($primary->is_active);
        $this->assertNull($this->level('nursery')->initialized_at);
        $this->assertNull($this->level('secondary')->initialized_at);

        $user = User::where('email', 'primary@sunrise.test')->firstOrFail();
        $this->assertSame(UserRole::LevelAdmin, $user->role);
        $this->assertSame($primary->id, $user->school_level_id);

        // Module calendar exists for primary only.
        $this->assertSame(1, AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $primary->id)->count());
        $this->assertSame(3, Term::withoutGlobalScope('level_module')
            ->where('school_level_id', $primary->id)->count());
        $this->assertSame(0, AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->level('secondary')->id)->count());

        // Dashboard loads directly, no level selector.
        $this->get('/level-admin/dashboard')->assertOk();
    }

    // 2: multi-level registration rejected in every shape.
    public function test_multi_level_registration_is_rejected(): void
    {
        foreach ([
            ['level_code' => ['primary', 'secondary']],
            ['levels' => ['primary', 'secondary'], 'level_code' => 'primary'],
            ['school_level_ids' => [2, 3], 'level_code' => 'primary'],
        ] as $i => $extra) {
            $this->post('/register', array_merge([
                'name' => 'Greedy Admin',
                'email' => "greedy{$i}@sunrise.test",
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ], $extra))->assertSessionHasErrors('level_code');
        }

        $this->assertSame(0, User::where('role', UserRole::LevelAdmin)->count());
        $this->assertSame(0, SchoolLevel::whereNotNull('initialized_at')->count());
    }

    // 3: each level initializes independently (secondary first, alone).
    public function test_each_level_initializes_independently(): void
    {
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');

        $this->assertNotNull($this->level('secondary')->initialized_at);
        $this->assertNull($this->level('primary')->initialized_at);
        $this->actingAs($secondaryAdmin)->get('/level-admin/dashboard')->assertOk();
        $this->actingAs($secondaryAdmin)->get('/level-admin/setup')->assertOk();
    }

    // 5: admin cannot switch level via URL/client parameters.
    public function test_admin_cannot_switch_to_another_level(): void
    {
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        $secondary = $this->level('secondary');

        $secondaryClass = SchoolClass::factory()->create([
            'school_level_id' => $secondary->id, 'section' => 'junior', 'name' => 'JSS1',
        ]);
        $secondaryStudent = Student::factory()->create([
            'school_level_id' => $secondary->id, 'class_id' => $secondaryClass->id,
        ]);

        // Manipulated parameters do not change the module context.
        $this->actingAs($primaryAdmin)
            ->get('/level-admin/dashboard?school_level_id='.$secondary->id.'&level=secondary')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('schoolLevel.code', 'primary'));

        // Cross-level records are invisible (404), not merely hidden.
        $this->actingAs($primaryAdmin)->get('/admin/students/'.$secondaryStudent->id)->assertNotFound();
        $this->actingAs($primaryAdmin)->get('/admin/classes/'.$secondaryClass->id)->assertNotFound();

        // Creating a record for another level is rejected.
        $this->actingAs($primaryAdmin)->post('/admin/classes', [
            'name' => 'JSS2', 'level' => 'Junior Secondary',
            'school_level_id' => $secondary->id, 'section' => 'junior',
            'capacity' => 40, 'is_active' => true,
        ])->assertSessionHasErrors('school_level_id');

        // Calendar of another level cannot be edited.
        $secondaryTerm = Term::withoutGlobalScope('level_module')
            ->where('school_level_id', $secondary->id)->firstOrFail();
        $this->actingAs($primaryAdmin)->put(
            "/admin/calendar/{$secondaryTerm->id}/{$secondary->id}",
            ['holiday_dates' => []]
        )->assertNotFound(); // scoped binding: other module's term is invisible
    }

    // 6: multiple admins per level, no cross-level authority.
    public function test_multiple_admins_same_level_without_cross_level_authority(): void
    {
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $this->register('secondary', 'sec@sunrise.test');
        $secondary = $this->level('secondary');

        $this->actingAs($primaryAdmin)->post('/admin/administrators', [
            'name' => 'Second Primary Admin',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($primaryAdmin)->post('/admin/administrators', [
            'name' => 'Third Primary Admin', 'email' => 'third@sunrise.test',
        ])->assertRedirect();

        $this->assertSame(3, User::where('role', UserRole::LevelAdmin)
            ->where('school_level_id', $this->level('primary')->id)->count());

        // Provisioning into another level is rejected.
        $this->actingAs($primaryAdmin)->post('/admin/administrators', [
            'name' => 'Intruder', 'school_level_id' => $secondary->id,
        ])->assertSessionHasErrors('school_level_id');
        $this->assertSame(1, User::where('role', UserRole::LevelAdmin)
            ->where('school_level_id', $secondary->id)->count());

        // Public registration into an initialized module is refused.
        $this->post('/logout');
        $this->post('/register', [
            'name' => 'Walk In', 'email' => 'walkin@sunrise.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'level_code' => 'primary',
        ])->assertSessionHasErrors('level_code');
    }

    // 7 + 8: secondary teacher JSS/SSS/both; no cross-level assignment.
    public function test_secondary_teacher_sections_and_no_cross_level_assignment(): void
    {
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        $this->register('primary', 'pri@sunrise.test');
        $secondary = $this->level('secondary');
        $primary = $this->level('primary');

        $teacher = Teacher::factory()->create(['school_level_id' => $secondary->id]);
        $eligibility = app(TeacherEligibilityService::class);

        // Both JSS and SSS: allowed, one module.
        $eligibility->syncEligibility($teacher, [
            ['school_level_id' => $secondary->id, 'sections' => ['junior', 'senior']],
        ]);
        $this->assertSame(2, $teacher->levelEligibilities()->count());

        $jss = SchoolClass::factory()->create(['school_level_id' => $secondary->id, 'section' => 'junior']);
        $sss = SchoolClass::factory()->create(['school_level_id' => $secondary->id, 'section' => 'senior']);
        $eligibility->assertEligibleForClass($teacher, $jss);
        $eligibility->assertEligibleForClass($teacher, $sss);

        // Cross-level eligibility rejected.
        try {
            $eligibility->syncEligibility($teacher, [
                ['school_level_id' => $primary->id, 'sections' => []],
            ]);
            $this->fail('Cross-level eligibility was accepted.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // Multi-level eligibility rejected.
        try {
            $eligibility->syncEligibility($teacher, [
                ['school_level_id' => $secondary->id, 'sections' => ['junior']],
                ['school_level_id' => $primary->id, 'sections' => []],
            ]);
            $this->fail('Multi-level eligibility was accepted.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // Assignment to a primary class rejected.
        $primaryClass = SchoolClass::factory()->create(['school_level_id' => $primary->id]);
        try {
            $eligibility->assertEligibleForClass($teacher, $primaryClass);
            $this->fail('Cross-level class assignment was accepted.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    // 9: terminology per module.
    public function test_learner_terminology_per_module(): void
    {
        $this->assertSame('pupil', LevelModule::learnerTerm('nursery'));
        $this->assertSame('pupils', LevelModule::learnerTerm('primary', true));
        $this->assertSame('student', LevelModule::learnerTerm('secondary'));
        $this->assertSame('Students', LevelModule::learnerLabel('secondary', true));

        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $this->actingAs($primaryAdmin)->get('/level-admin/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('module.code', 'primary')
                ->where('module.learner_term_plural', 'pupils'));
    }

    // 10: adding a module does not damage existing module data.
    public function test_adding_a_module_preserves_existing_module_data(): void
    {
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $primary = $this->level('primary');
        $class = SchoolClass::factory()->create(['school_level_id' => $primary->id, 'name' => 'Primary 4']);
        $student = Student::factory()->create(['school_level_id' => $primary->id, 'class_id' => $class->id]);
        $subject = Subject::factory()->create(['school_level_id' => $primary->id]);

        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');

        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'school_level_id' => $primary->id]);
        $this->assertDatabaseHas('students', ['id' => $student->id, 'school_level_id' => $primary->id]);
        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'school_level_id' => $primary->id]);
        $this->assertSame($primaryAdmin->id, $this->level('primary')->initialized_by);

        // New module sees none of the existing module's records.
        $this->actingAs($secondaryAdmin)->get('/admin/students/'.$student->id)->assertNotFound();
        $this->actingAs($primaryAdmin)->get('/admin/students/'.$student->id)->assertOk();
    }

    // 11: repeated initialization creates no duplicates.
    public function test_repeated_initialization_is_idempotent(): void
    {
        $admin = $this->register('primary', 'pri@sunrise.test');
        $primary = $this->level('primary');
        $service = app(LevelModuleService::class);

        $service->initialize($primary, $admin);
        $service->initialize($primary->refresh(), $admin);

        $this->assertSame(1, AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $primary->id)->count());
        $this->assertSame(3, Term::withoutGlobalScope('level_module')
            ->where('school_level_id', $primary->id)->count());
        $this->assertSame(1, User::where('role', UserRole::LevelAdmin)
            ->where('school_level_id', $primary->id)->count());
    }

    // 12: existing data survives the architecture migration shape —
    // legacy admin deactivated (not converted), level admins mapped.
    public function test_legacy_super_admin_has_no_operational_access(): void
    {
        $legacy = User::factory()->create([
            'role' => UserRole::Admin,
            'school_level_id' => null,
            'is_active' => false,
            'password' => Hash::make('password123'),
        ]);

        // Cannot log in, cannot reach operational routes even if a
        // session somehow exists.
        $this->post('/login', [
            'identifier' => $legacy->email, 'password' => 'password123',
        ])->assertSessionHasErrors('identifier');
        // Inactive-account middleware ejects any legacy session.
        $this->actingAs($legacy)->get('/admin/students')->assertRedirect('/login');
        $this->actingAs($legacy)->get('/level-admin/dashboard')->assertRedirect('/login');
    }

    // 13: backend authorization prevents cross-level access for
    // teachers and learners too, not just administrators.
    public function test_backend_prevents_cross_level_access_for_teacher_and_learner(): void
    {
        $this->register('primary', 'pri@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        $primary = $this->level('primary');
        $secondary = $this->level('secondary');

        $primaryClass = SchoolClass::factory()->create(['school_level_id' => $primary->id]);
        $primaryStudent = Student::factory()->create([
            'school_level_id' => $primary->id, 'class_id' => $primaryClass->id,
        ]);

        // Secondary teacher querying primary learners sees none.
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $secondary->id,
        ]);
        Teacher::factory()->create([
            'user_id' => $teacherUser->id, 'school_level_id' => $secondary->id,
        ]);
        $this->actingAs($teacherUser);
        $this->assertNull(Student::find($primaryStudent->id));
        $this->assertSame(0, Student::where('school_level_id', $primary->id)->count());

        // Secondary learner portal contains only their own module data.
        $secondaryClass = SchoolClass::factory()->create([
            'school_level_id' => $secondary->id, 'section' => 'junior',
        ]);
        $learner = Student::factory()->create([
            'school_level_id' => $secondary->id, 'class_id' => $secondaryClass->id,
        ]);
        $learnerUser = User::factory()->create([
            'role' => UserRole::Student, 'school_level_id' => $secondary->id,
        ]);
        $learner->update(['user_id' => $learnerUser->id]);

        $this->actingAs($learnerUser)->get('/portal/dashboard')->assertOk();
        $this->assertNull(Student::find($primaryStudent->id));
    }

    public function test_csv_import_is_restricted_to_importing_module(): void
    {
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $this->register('secondary', 'sec@sunrise.test');
        $primary = $this->level('primary');

        $rows = [
            1 => [
                'first_name' => 'Adaeze', 'last_name' => 'Okafor', 'date_of_birth' => '2014-05-17',
                'gender' => 'female', 'school_level' => 'primary',
                'guardian_name' => 'Mrs Okafor', 'guardian_phone' => '08031234567',
                'guardian_relationship' => 'Mother', 'admission_number' => 'PRI-001',
            ],
            2 => [
                'first_name' => 'Bola', 'last_name' => 'Ade', 'date_of_birth' => '2012-05-17',
                'gender' => 'male', 'school_level' => 'secondary',
                'guardian_name' => 'Mr Ade', 'guardian_phone' => '08031234568',
                'guardian_relationship' => 'Father', 'admission_number' => 'SEC-001',
            ],
        ];

        $this->actingAs($primaryAdmin)
            ->post('/admin/import/confirm', ['entity' => 'students', 'rows' => $rows])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('result.imported', 1)
                ->where('result.skipped', 1)
                ->where('result.errors.0.field', 'school_level'));

        $this->assertDatabaseHas('students', [
            'admission_number' => 'PRI-001', 'school_level_id' => $primary->id,
        ]);
        $this->assertDatabaseMissing('students', ['admission_number' => 'SEC-001']);

        // Teacher import stamps the importing module on teacher + account.
        $this->actingAs($primaryAdmin)
            ->post('/admin/import/confirm', ['entity' => 'teachers', 'rows' => [1 => [
                'first_name' => 'Chidi', 'last_name' => 'Eze', 'date_of_birth' => '1990-03-02',
                'gender' => 'male', 'phone' => '08039876543', 'email' => 'chidi@sunrise.test',
            ]]])
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('result.imported', 1));

        $teacher = Teacher::withoutGlobalScope('level_module')
            ->where('email', 'chidi@sunrise.test')->firstOrFail();
        $this->assertSame($primary->id, $teacher->school_level_id);
        $this->assertSame($primary->id, $teacher->user->school_level_id);
    }

    public function test_login_routes_each_admin_to_own_module(): void
    {
        $this->register('nursery', 'nur@sunrise.test');

        $this->post('/login', [
            'identifier' => 'nur@sunrise.test', 'password' => 'password123',
        ])->assertRedirect('/level-admin/dashboard');

        $this->get('/level-admin/dashboard')
            ->assertInertia(fn ($page) => $page->where('schoolLevel.code', 'nursery'));
    }
}
