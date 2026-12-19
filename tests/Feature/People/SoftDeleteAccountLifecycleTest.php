<?php

namespace Tests\Feature\People;

use App\Enums\StudentStatus;
use App\Enums\TeacherStatus;
use App\Enums\UserRole;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\StudentService;
use App\Services\TeacherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoftDeleteAccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_and_restoring_an_active_student_controls_portal_access(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'is_active' => true,
        ]);
        $student = Student::factory()->create(['user_id' => $user->id]);

        $service = app(StudentService::class);
        $service->delete($student);

        $this->assertSoftDeleted('students', ['id' => $student->id]);
        $this->assertFalse($user->fresh()->is_active);

        $restored = $service->restore($student->id);

        $this->assertNull($restored->deleted_at);
        $this->assertSame(StudentStatus::Active, $restored->status);
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_restoring_a_transferred_student_preserves_status_and_keeps_portal_disabled(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'is_active' => true,
        ]);
        $student = Student::factory()->create([
            'user_id' => $user->id,
            'status' => StudentStatus::Transferred,
        ]);

        $service = app(StudentService::class);
        $service->delete($student);
        $restored = $service->restore($student->id);

        $this->assertSame(StudentStatus::Transferred, $restored->status);
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_restoring_a_retired_teacher_does_not_reactivate_the_teacher_or_account(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher,
            'is_active' => true,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id,
            'status' => TeacherStatus::Retired,
        ]);

        $service = app(TeacherService::class);
        $service->delete($teacher);
        $restored = $service->restore($teacher->id);

        $this->assertNull($restored->deleted_at);
        $this->assertSame(TeacherStatus::Retired, $restored->status);
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_restoring_an_active_teacher_reenables_the_account(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher,
            'is_active' => true,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id,
            'status' => TeacherStatus::Active,
        ]);

        $service = app(TeacherService::class);
        $service->delete($teacher);
        $restored = $service->restore($teacher->id);

        $this->assertSame(TeacherStatus::Active, $restored->status);
        $this->assertTrue($user->fresh()->is_active);
    }
}
