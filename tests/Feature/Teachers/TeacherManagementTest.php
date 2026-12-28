<?php

namespace Tests\Feature\Teachers;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\SchoolLevel;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role'                  => UserRole::LevelAdmin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);
    }

    private function qualify(Teacher $teacher, SchoolClass $class): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $class->update(['school_level_id' => $level->id, 'section' => 'general']);
        DB::table('teacher_level_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'school_level_id' => $level->id, 'section' => 'general',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_admin_can_view_teachers_list(): void
    {
        Teacher::factory()->count(3)->create();

        $response = $this->actingAs($this->admin)->get('/admin/teachers');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Teachers/Index'));
    }

    public function test_admin_can_register_a_teacher(): void
    {
        $payload = [
            'first_name'    => 'Jane',
            'last_name'     => 'Mwangi',
            'date_of_birth' => '1985-03-10',
            'gender'        => 'female',
            'date_joined'   => now()->toDateString(),
            'phone'         => '+254711000001',
            'email'         => 'jane.okafor@school.edu.ng',
            'qualification' => 'B.Ed',
            'specialization'=> 'Mathematics',
        ];

        $response = $this->actingAs($this->admin)->post('/admin/teachers', $payload);
        $response->assertRedirect();
        $response->assertSessionHas('success', fn ($message) => str_contains($message, 'Initial Login ID: SRM-TCH-') && str_contains($message, 'Temporary password:') && str_contains($message, 'Copy these credentials now.'));

        $this->assertDatabaseHas('teachers', ['first_name' => 'Jane', 'last_name' => 'Mwangi']);
        $teacher = Teacher::where('first_name', 'Jane')->firstOrFail();
        $this->assertNotNull($teacher->user);
        $this->assertNull($teacher->user->email);
        $this->assertStringStartsWith('SRM-TCH-', $teacher->user->login_id);

        $teacher = Teacher::where('first_name', 'Jane')->first();
        $this->assertStringStartsWith('TCH-', $teacher->employee_number);
    }

    public function test_portal_user_account_is_created_on_teacher_registration(): void
    {
        $this->actingAs($this->admin)->post('/admin/teachers', [
            'first_name'  => 'Paul',
            'last_name'   => 'Njoroge',
            'date_of_birth' => '1980-01-01',
            'gender'      => 'male',
            'date_joined' => now()->toDateString(),
            'phone'       => '+254700000099',
            'email'       => 'paul@school.edu.ng',
        ]);

        $teacher = Teacher::where('first_name', 'Paul')->firstOrFail();
        $user = $teacher->user;
        $this->assertNotNull($user);
        $this->assertNull($user->email);
        $this->assertStringStartsWith('SRM-TCH-', $user->login_id);
        $this->assertEquals('teacher', $user->role->value);
        $this->assertTrue($user->force_password_change);
    }

    public function test_duplicate_external_registration_number_is_rejected(): void
    {
        Teacher::factory()->create(['external_registration_number' => 'TSC-001']);

        $response = $this->actingAs($this->admin)->post('/admin/teachers', [
            'first_name'    => 'Mary',
            'last_name'     => 'Kamau',
            'date_of_birth' => '1990-01-01',
            'gender'        => 'female',
            'date_joined'   => now()->toDateString(),
            'phone'         => '+254700000002',
            'email'         => 'mary@school.edu.ng',
            'external_registration_number' => 'TSC-001',
        ]);

        $response->assertSessionHasErrors('external_registration_number');
    }

    public function test_admin_can_update_teacher(): void
    {
        $teacher = Teacher::factory()->create();

        $response = $this->actingAs($this->admin)->put("/admin/teachers/{$teacher->id}", [
            'first_name'    => 'Updated',
            'last_name'     => $teacher->last_name,
            'date_of_birth' => $teacher->date_of_birth->toDateString(),
            'gender'        => $teacher->gender->value,
            'date_joined'   => $teacher->date_joined->toDateString(),
            'phone'         => $teacher->phone,
            'status'        => 'active',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('teachers', ['id' => $teacher->id, 'first_name' => 'Updated']);
    }

    public function test_admin_can_assign_teacher_to_class(): void
    {
        $teacher = Teacher::factory()->create();
        $class   = SchoolClass::factory()->create();
        $this->qualify($teacher, $class);

        $this->actingAs($this->admin)->post("/admin/teachers/{$teacher->id}/assign-class", [
            'class_id'        => $class->id,
            'is_class_teacher' => false,
        ]);

        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $teacher->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_only_one_class_teacher_per_class(): void
    {
        $teacher1 = Teacher::factory()->create();
        $teacher2 = Teacher::factory()->create();
        $class    = SchoolClass::factory()->create();
        $this->qualify($teacher1, $class);
        $this->qualify($teacher2, $class);

        $this->actingAs($this->admin)->post("/admin/teachers/{$teacher1->id}/assign-class", [
            'class_id' => $class->id, 'is_class_teacher' => true,
        ]);

        $response = $this->actingAs($this->admin)->post("/admin/teachers/{$teacher2->id}/assign-class", [
            'class_id' => $class->id, 'is_class_teacher' => true,
        ]);

        $response->assertSessionHasErrors('general');
    }

    public function test_deleting_teacher_deactivates_user_account(): void
    {
        $teacher = Teacher::factory()->create();
        $user    = User::factory()->teacher()->create();
        $teacher->update(['user_id' => $user->id]);

        $this->actingAs($this->admin)->delete("/admin/teachers/{$teacher->id}");

        $this->assertSoftDeleted('teachers', ['id' => $teacher->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
    }

    public function test_teacher_cannot_access_admin_teacher_routes(): void
    {
        $teacherUser = User::factory()->teacher()->create([
            'is_active' => true, 'force_password_change' => false,
        ]);

        $response = $this->actingAs($teacherUser)->get('/admin/teachers');
        $response->assertStatus(403);
    }
}
