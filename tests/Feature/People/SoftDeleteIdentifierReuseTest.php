<?php

namespace Tests\Feature\People;

use App\DTO\CreateSubjectDTO;
use App\Exceptions\StudentException;
use App\Exceptions\TeacherException;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\StudentService;
use App\Services\SubjectService;
use App\Services\TeacherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoftDeleteIdentifierReuseTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleted_subject_name_and_code_can_be_reused(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);
        $deleted = Subject::factory()->create([
            'name' => 'Mathematics',
            'code' => 'MATH',
            'school_level_id' => $level->id,
            'section' => 'general',
        ]);
        $category = $deleted->category;
        $deleted->delete();

        $created = app(SubjectService::class)->create(new CreateSubjectDTO(
            name: 'Mathematics',
            code: 'MATH',
            schoolLevelId: $level->id,
            section: 'general',
            category: $category,
            description: null,
            isActive: true,
            isCompulsory: false,
            passMark: 40,
            maxMark: 100,
        ));

        $this->assertDatabaseHas('subjects', [
            'id' => $created->id,
            'name' => 'Mathematics',
            'code' => 'MATH',
            'deleted_at' => null,
        ]);
    }

    public function test_deleted_student_external_identifier_can_be_reused(): void
    {
        $deleted = Student::factory()->create([
            'external_registration_number' => 'STU-EXT-001',
        ]);

        app(StudentService::class)->delete($deleted);

        $created = Student::factory()->create([
            'external_registration_number' => 'STU-EXT-001',
        ]);

        $this->assertDatabaseHas('students', [
            'id' => $created->id,
            'external_registration_number' => 'STU-EXT-001',
            'deleted_at' => null,
        ]);
    }

    public function test_deleted_teacher_external_identifier_can_be_reused(): void
    {
        $deleted = Teacher::factory()->create([
            'external_registration_number' => 'TCH-EXT-001',
        ]);

        app(TeacherService::class)->delete($deleted);

        $created = Teacher::factory()->create([
            'external_registration_number' => 'TCH-EXT-001',
        ]);

        $this->assertDatabaseHas('teachers', [
            'id' => $created->id,
            'external_registration_number' => 'TCH-EXT-001',
            'deleted_at' => null,
        ]);
    }

    public function test_student_restore_fails_when_another_active_student_uses_the_identifier(): void
    {
        $deleted = Student::factory()->create([
            'external_registration_number' => 'STU-EXT-002',
        ]);
        $deleted->delete();

        Student::factory()->create([
            'external_registration_number' => 'STU-EXT-002',
        ]);

        $this->expectException(StudentException::class);

        app(StudentService::class)->restore($deleted->id);
    }

    public function test_teacher_restore_fails_when_another_active_teacher_uses_the_identifier(): void
    {
        $deleted = Teacher::factory()->create([
            'external_registration_number' => 'TCH-EXT-002',
        ]);
        $deleted->delete();

        Teacher::factory()->create([
            'external_registration_number' => 'TCH-EXT-002',
        ]);

        $this->expectException(TeacherException::class);

        app(TeacherService::class)->restore($deleted->id);
    }
}
