<?php

namespace Tests\Feature\Authorization;

use App\Enums\UserRole;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class StudentPolicyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_cannot_view_students_outside_assigned_classes(): void
    {
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher,
            'is_active' => true,
        ]);
        $teacher = Teacher::factory()->create(['user_id' => $teacherUser->id]);
        $assignedClass = SchoolClass::factory()->create();
        $otherClass = SchoolClass::factory()->create();
        $assignedStudent = Student::factory()->create(['class_id' => $assignedClass->id]);
        $otherStudent = Student::factory()->create(['class_id' => $otherClass->id]);

        DB::table('teacher_classes')->insert([
            'teacher_id' => $teacher->id,
            'class_id' => $assignedClass->id,
            'is_class_teacher' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue(Gate::forUser($teacherUser)->allows('view', $assignedStudent));
        $this->assertFalse(Gate::forUser($teacherUser)->allows('view', $otherStudent));
    }

    public function test_stream_specific_subject_teacher_cannot_view_another_streams_students(): void
    {
        // Subject-teacher stream scoping is a Secondary model; Primary
        // pupils follow their stream's class teacher instead.
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $secondary->id, 
        ]);
        $science = Stream::create([
            'class_id' => $class->id,
            'name' => 'Science',
            'capacity' => 40,
            'is_active' => true,
        ]);
        $arts = Stream::create([
            'class_id' => $class->id,
            'name' => 'Arts',
            'capacity' => 40,
            'is_active' => true,
        ]);

        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher,
            'is_active' => true,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $teacherUser->id,
            'school_level_id' => $secondary->id, 
        ]);
        $subject = Subject::factory()->create([
            'school_level_id' => $secondary->id, 
        ]);
        $scienceStudent = Student::factory()->create([
            'class_id' => $class->id,
            'stream_id' => $science->id,
            'school_level_id' => $secondary->id, 
        ]);
        $artsStudent = Student::factory()->create([
            'class_id' => $class->id,
            'stream_id' => $arts->id,
            'school_level_id' => $secondary->id, 
        ]);

        DB::table('teacher_subjects')->insert([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'stream_id' => $science->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue(Gate::forUser($teacherUser)->allows('view', $scienceStudent));
        $this->assertFalse(Gate::forUser($teacherUser)->allows('view', $artsStudent));
    }

    public function test_parent_can_view_only_a_linked_child(): void
    {
        $parentUser = User::factory()->create([
            'role' => UserRole::Parent,
            'is_active' => true,
        ]);
        $guardian = Guardian::create([
            'user_id' => $parentUser->id,
            'first_name' => 'Ada',
            'last_name' => 'Okafor',
            'phone' => '+2348012345678',
        ]);
        $child = Student::factory()->create();
        $otherChild = Student::factory()->create();

        DB::table('student_guardian')->insert([
            'student_id' => $child->id,
            'guardian_id' => $guardian->id,
            'relationship' => 'Mother',
            'is_primary' => true,
            'is_emergency_contact' => true,
            'can_pick_up' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue(Gate::forUser($parentUser)->allows('view', $child));
        $this->assertFalse(Gate::forUser($parentUser)->allows('view', $otherChild));
    }

    public function test_teacher_cannot_enumerate_all_students_through_policy(): void
    {
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher,
            'is_active' => true,
        ]);

        $this->assertFalse(Gate::forUser($teacherUser)->allows('viewAny', Student::class));
    }
}
