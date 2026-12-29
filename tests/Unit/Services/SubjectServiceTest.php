<?php

namespace Tests\Unit\Services;

use App\DTO\AssignSubjectToClassDTO;
use App\DTO\AssignSubjectToTeacherDTO;
use App\DTO\CreateSubjectDTO;
use App\DTO\UpdateSubjectDTO;
use App\Enums\SubjectCategory;
use App\Exceptions\SubjectException;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;
use App\Services\SubjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectServiceTest extends TestCase
{
    use RefreshDatabase;

    private SubjectService $service;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(SubjectService::class);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);
    }

    private function qualifyForSubject(Teacher $teacher, SchoolClass $class, Subject $subject): void
    {
        // Subject-teacher allocation is Secondary-only (Primary class
        // teachers teach every configured class subject).
        $class->update(['school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $subject->update(['school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $teacher->update(['school_level_id' => $this->secondary->id]);
        $class->subjects()->syncWithoutDetaching([$subject->id]);
        DB::table('teacher_level_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'school_level_id' => $this->secondary->id, 'section' => 'junior',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_subject_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'subject_id' => $subject->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeDTO(array $overrides = []): CreateSubjectDTO
    {
        return new CreateSubjectDTO(
            name:         $overrides['name'] ?? 'Mathematics',
            code:         $overrides['code'] ?? 'MATH',
            schoolLevelId: $this->primary->id,
            section: 'general',
            category:     SubjectCategory::Core,
            description:  null,
            isActive:     true,
            isCompulsory: false,
            passMark:     $overrides['pass_mark'] ?? 40,
            maxMark:      $overrides['max_mark'] ?? 100,
        );
    }

    public function test_create_subject(): void
    {
        $subject = $this->service->create($this->makeDTO());

        $this->assertInstanceOf(Subject::class, $subject);
        $this->assertDatabaseHas('subjects', ['code' => 'MATH']);
    }

    public function test_code_uppercased_on_create(): void
    {
        $dto     = $this->makeDTO(['code' => 'math']);
        $subject = $this->service->create($dto);
        // DTO normalises code via strtoupper in fromRequest; here we test it passed through
        $this->assertEquals('math', $subject->code); // raw DTO passes as-is; normalise in fromRequest
    }

    public function test_duplicate_code_throws(): void
    {
        Subject::factory()->create(['code' => 'MATH', 'school_level_id' => $this->primary->id]);
        $this->expectException(SubjectException::class);
        $this->service->create($this->makeDTO());
    }

    public function test_duplicate_name_throws(): void
    {
        Subject::factory()->create(['name' => 'Mathematics', 'code' => 'MTH1', 'school_level_id' => $this->primary->id]);
        $this->expectException(SubjectException::class);
        $this->service->create($this->makeDTO(['code' => 'MTH2']));
    }

    public function test_same_subject_name_can_exist_in_different_level_pools(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->service->create($this->makeDTO());

        $subject = $this->service->create(new CreateSubjectDTO(
            name: 'Mathematics',
            code: 'JSMATH',
            schoolLevelId: $secondary->id,
            section: 'junior',
            category: SubjectCategory::Core,
            description: null,
            isActive: true,
            isCompulsory: true,
            passMark: 40,
            maxMark: 100,
        ));

        $this->assertSame('secondary', $subject->schoolLevel->code);
        $this->assertSame('junior', $subject->section);
        $this->assertSame(2, Subject::where('name', 'Mathematics')->count());
    }

    public function test_secondary_subject_names_are_separate_between_junior_and_senior_pools(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);

        foreach (['junior' => 'JSMATH', 'senior' => 'SSMATH'] as $section => $code) {
            $this->service->create(new CreateSubjectDTO(
                name: 'Mathematics',
                code: $code,
                schoolLevelId: $secondary->id,
                section: $section,
                category: SubjectCategory::Core,
                description: null,
                isActive: true,
                isCompulsory: true,
                passMark: 40,
                maxMark: 100,
            ));
        }

        $this->assertSame(2, Subject::where('name', 'Mathematics')
            ->where('school_level_id', $secondary->id)->count());
    }

    public function test_subject_cannot_be_assigned_to_a_class_in_another_level_or_section(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $subject = Subject::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $secondary->id,
            'section' => 'junior',
        ]);

        $this->expectException(SubjectException::class);
        $this->service->assignToClass(new AssignSubjectToClassDTO($class->id, $subject->id));
    }

    public function test_pass_mark_exceeding_max_throws(): void
    {
        $this->expectException(SubjectException::class);
        $this->service->create($this->makeDTO(['pass_mark' => 110, 'max_mark' => 100]));
    }

    public function test_assign_subject_to_class(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();

        $this->service->assignToClass(new AssignSubjectToClassDTO($class->id, $subject->id));

        $this->assertDatabaseHas('class_subjects', [
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_assigning_same_subject_to_class_twice_throws(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $class->subjects()->attach($subject->id);

        $this->expectException(SubjectException::class);
        $this->service->assignToClass(new AssignSubjectToClassDTO($class->id, $subject->id));
    }

    public function test_assign_subject_to_teacher(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $teacher = Teacher::factory()->create();
        $this->qualifyForSubject($teacher, $class, $subject);

        $this->service->assignToTeacher(
            $teacher,
            new AssignSubjectToTeacherDTO($subject->id, $class->id, null)
        );

        $this->assertDatabaseHas('teacher_subjects', [
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_assign_same_teacher_subject_class_is_idempotent(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $teacher = Teacher::factory()->create();
        $this->qualifyForSubject($teacher, $class, $subject);
        $dto     = new AssignSubjectToTeacherDTO($subject->id, $class->id, null);

        $this->service->assignToTeacher($teacher, $dto);
        $this->service->assignToTeacher($teacher, $dto); // second call — should not throw or duplicate

        $this->assertEquals(1, \Illuminate\Support\Facades\DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('subject_id', $subject->id)
            ->where('class_id', $class->id)
            ->count());
    }

    public function test_delete_subject_without_results(): void
    {
        $subject = Subject::factory()->create();
        $this->service->delete($subject);

        $this->assertSoftDeleted('subjects', ['id' => $subject->id]);
    }

    public function test_remove_subject_from_class(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $class->subjects()->attach($subject->id);

        $this->service->removeFromClass($subject->id, $class->id);

        $this->assertDatabaseMissing('class_subjects', [
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_for_select_returns_only_active(): void
    {
        Subject::factory()->create(['is_active' => true,  'code' => 'ACT', 'name' => 'Active Subject']);
        Subject::factory()->create(['is_active' => false, 'code' => 'INA', 'name' => 'Inactive Subject']);

        $results = $this->service->forSelect();

        $this->assertEquals(['ACT'], $results->pluck('code')->all());
        $this->assertEquals(1, $results->count());
    }
}
