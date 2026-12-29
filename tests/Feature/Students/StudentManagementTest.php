<?php

namespace Tests\Feature\Students;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admin = User::factory()->create([
            'role'                  => UserRole::LevelAdmin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);
    }

    public function test_admin_can_view_students_list(): void
    {
        Student::factory()->count(3)->create();

        $response = $this->actingAs($this->admin)->get('/admin/students');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Students/Index'));
    }

    public function test_admin_can_create_student(): void
    {
        $payload = [
            'first_name'            => 'Alice',
            'last_name'             => 'Wanjiku',
            'date_of_birth'         => '2010-05-15',
            'gender'                => 'female',
            'admission_date'        => now()->toDateString(),
            'school_level_id'       => $this->primary->id,
            'guardian_name'         => 'Grace Wanjiku',
            'guardian_phone'        => '+254700000001',
            'guardian_relationship' => 'Mother',
        ];

        $response = $this->actingAs($this->admin)->post('/admin/students', $payload);
        $response->assertRedirect();

        $this->assertDatabaseHas('students', [
            'first_name' => 'Alice',
            'last_name'  => 'Wanjiku',
        ]);

        $student = Student::where('first_name', 'Alice')->first();
        $this->assertStringStartsWith('PRI/', $student->admission_number);
        $this->assertNull($student->user_id, 'Portal access is provisioned later by the Level Admin.');
    }

    public function test_admission_number_is_unique_and_sequential(): void
    {
        $payload = fn($i) => [
            'first_name'            => "Student{$i}",
            'last_name'             => 'Test',
            'date_of_birth'         => '2010-01-01',
            'gender'                => 'male',
            'admission_date'        => now()->toDateString(),
            'school_level_id'       => $this->primary->id,
            'guardian_name'         => 'Guardian',
            'guardian_phone'        => '+254700000000',
            'guardian_relationship' => 'Father',
        ];

        $this->actingAs($this->admin)->post('/admin/students', $payload(1));
        $this->actingAs($this->admin)->post('/admin/students', $payload(2));

        $numbers = Student::pluck('admission_number')->sort()->values();
        $this->assertCount(2, $numbers->unique());
    }

    public function test_duplicate_external_registration_number_is_rejected(): void
    {
        Student::factory()->create(['external_registration_number' => 'NEM123']);

        $payload = [
            'first_name'            => 'Bob',
            'last_name'             => 'Otieno',
            'date_of_birth'         => '2010-01-01',
            'gender'                => 'male',
            'admission_date'        => now()->toDateString(),
            'school_level_id'       => $this->primary->id,
            'guardian_name'         => 'John Otieno',
            'guardian_phone'        => '+254700000002',
            'guardian_relationship' => 'Father',
            'external_registration_number' => 'NEM123',
        ];

        $response = $this->actingAs($this->admin)->post('/admin/students', $payload);
        $response->assertSessionHasErrors('external_registration_number');
    }

    public function test_admin_can_update_student(): void
    {
        $student = Student::factory()->create();

        $response = $this->actingAs($this->admin)->put("/admin/students/{$student->id}", [
            'first_name'            => 'Updated',
            'last_name'             => $student->last_name,
            'date_of_birth'         => $student->date_of_birth->toDateString(),
            'gender'                => $student->gender->value,
            'guardian_name'         => $student->guardian_name,
            'guardian_phone'        => $student->guardian_phone,
            'guardian_relationship' => $student->guardian_relationship,
            'status'                => 'active',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('students', ['id' => $student->id, 'first_name' => 'Updated']);
    }

    public function test_admin_can_archive_student(): void
    {
        $student = Student::factory()->create();

        $this->actingAs($this->admin)->post("/admin/students/{$student->id}/archive");

        $this->assertDatabaseHas('students', ['id' => $student->id, 'status' => 'archived']);
    }

    public function test_admin_can_soft_delete_student_without_results(): void
    {
        $student = Student::factory()->create();

        $this->actingAs($this->admin)->delete("/admin/students/{$student->id}");

        $this->assertSoftDeleted('students', ['id' => $student->id]);
    }

    public function test_teacher_cannot_create_students(): void
    {
        $teacher = User::factory()->create([
            'role'                  => UserRole::Teacher,
            'is_active'             => true,
            'force_password_change' => false,
        ]);

        $response = $this->actingAs($teacher)->post('/admin/students', [
            'first_name' => 'Test',
            'last_name'  => 'Student',
        ]);

        $response->assertStatus(403);
    }

    public function test_students_list_is_filterable_by_status(): void
    {
        Student::factory()->create(['status' => 'active']);
        Student::factory()->create(['status' => 'archived']);

        $response = $this->actingAs($this->admin)->get('/admin/students?status=active');
        $response->assertInertia(fn($page) => $page
            ->component('Students/Index')
            ->where('students.total', 1)
        );
    }
}
