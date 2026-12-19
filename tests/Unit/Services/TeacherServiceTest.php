<?php

namespace Tests\Unit\Services;

use App\DTO\CreateTeacherDTO;
use App\Enums\Gender;
use App\Exceptions\TeacherException;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use Illuminate\Support\Facades\DB;
use App\Models\Teacher;
use App\Services\TeacherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherServiceTest extends TestCase
{
    use RefreshDatabase;

    private TeacherService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TeacherService::class);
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

    private function makeDTO(array $overrides = []): CreateTeacherDTO
    {
        static $i = 0;
        $i++;
        return new CreateTeacherDTO(
            firstName:      $overrides['first_name'] ?? 'John',
            lastName:       $overrides['last_name'] ?? 'Doe',
            middleName:     null,
            dateOfBirth:    Carbon::parse('1985-01-01'),
            gender:         Gender::Male,
            dateJoined:     Carbon::today(),
            phone:          '+254700000000',
            qualification:  'B.Ed',
            specialization: 'Mathematics',
            externalRegistrationNumber: $overrides['external_registration_number'] ?? null,
            nationalId:     null,
            address:        null,
            email:          $overrides['email'] ?? "teacher{$i}@school.edu.ng",
            password:       null,
        );
    }

    public function test_create_generates_employee_number(): void
    {
        $teacher = $this->service->create($this->makeDTO());
        $this->assertStringStartsWith('TCH-', $teacher->employee_number);
    }

    public function test_two_teachers_get_sequential_numbers(): void
    {
        $t1 = $this->service->create($this->makeDTO());
        $t2 = $this->service->create($this->makeDTO());
        $this->assertNotEquals($t1->employee_number, $t2->employee_number);
    }

    public function test_create_throws_on_duplicate_external_registration_number(): void
    {
        Teacher::factory()->create(['external_registration_number' => 'TSC-999']);
        $this->expectException(TeacherException::class);
        $this->service->create($this->makeDTO(['external_registration_number' => 'TSC-999']));
    }

    public function test_create_also_creates_portal_user(): void
    {
        $teacher = $this->service->create($this->makeDTO(['email' => 'newteacher@school.edu.ng']));
        $this->assertNotNull($teacher->user);
        $this->assertNull($teacher->user->email);
        $this->assertStringStartsWith('SRM-TCH-', $teacher->user->login_id);
        $this->assertTrue($teacher->user->force_password_change);
    }

    public function test_initial_credentials_are_returned_once_and_only_the_hash_is_stored(): void
    {
        $creation = $this->service->createWithCredentials($this->makeDTO());

        $this->assertStringStartsWith('SRM-TCH-', $creation->loginId);
        $this->assertNotEmpty($creation->temporaryPassword);
        $this->assertSame($creation->loginId, $creation->teacher->user->login_id);
        $this->assertTrue(Hash::check($creation->temporaryPassword, $creation->teacher->user->password));
        $this->assertNotSame($creation->temporaryPassword, $creation->teacher->user->password);
        $this->assertTrue($creation->teacher->user->force_password_change);
    }

    public function test_assign_to_class_creates_pivot_record(): void
    {
        $teacher = Teacher::factory()->create();
        $class   = SchoolClass::factory()->create();
        $this->qualify($teacher, $class);

        $this->service->assignToClass($teacher, $class, false);

        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $teacher->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_second_class_teacher_throws(): void
    {
        $teacher1 = Teacher::factory()->create();
        $teacher2 = Teacher::factory()->create();
        $class    = SchoolClass::factory()->create();
        $this->qualify($teacher1, $class);
        $this->qualify($teacher2, $class);

        $this->service->assignToClass($teacher1, $class, true);

        $this->expectException(TeacherException::class);
        $this->service->assignToClass($teacher2, $class, true);
    }
}
