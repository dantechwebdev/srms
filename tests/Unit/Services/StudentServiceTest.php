<?php

namespace Tests\Unit\Services;

use App\DTO\CreateStudentDTO;
use App\Enums\Gender;
use App\Exceptions\StudentException;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Services\StudentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentServiceTest extends TestCase
{
    use RefreshDatabase;

    private StudentService $service;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StudentService::class);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
    }

    private function makeDTO(array $overrides = []): CreateStudentDTO
    {
        return new CreateStudentDTO(
            firstName:             $overrides['first_name'] ?? 'Alice',
            lastName:              $overrides['last_name'] ?? 'Test',
            middleName:            null,
            dateOfBirth:           Carbon::parse('2010-01-01'),
            gender:                Gender::Female,
            admissionDate:         Carbon::today(),
            schoolLevelId:         $this->primary->id,
            guardianName:          'Guardian',
            guardianPhone:         '+254700000000',
            guardianEmail:         null,
            guardianRelationship:  'Mother',
            address:               null,
            externalRegistrationNumber: $overrides['external_registration_number'] ?? null,
            birthCertificateNumber: null,
        );
    }

    public function test_create_generates_admission_number(): void
    {
        $student = $this->service->create($this->makeDTO());

        $this->assertNotEmpty($student->admission_number);
        $this->assertStringStartsWith('ADM-', $student->admission_number);
    }

    public function test_create_two_students_get_sequential_numbers(): void
    {
        $s1 = $this->service->create($this->makeDTO(['first_name' => 'Alice']));
        $s2 = $this->service->create($this->makeDTO(['first_name' => 'Bob']));

        $this->assertNotEquals($s1->admission_number, $s2->admission_number);
    }

    public function test_create_throws_on_duplicate_external_registration_number(): void
    {
        Student::factory()->create(['external_registration_number' => 'NEM-001']);

        $this->expectException(StudentException::class);
        $this->service->create($this->makeDTO(['external_registration_number' => 'NEM-001']));
    }

    public function test_archive_sets_status_to_archived(): void
    {
        $student = Student::factory()->create(['status' => 'active']);
        $this->service->archive($student);

        $this->assertEquals('archived', $student->fresh()->status->value);
    }

    public function test_delete_without_results_succeeds(): void
    {
        $student = Student::factory()->create();
        $this->service->delete($student);

        $this->assertSoftDeleted('students', ['id' => $student->id]);
    }

    public function test_restore_reactivates_student(): void
    {
        $student = Student::factory()->create(['status' => 'active']);
        $student->delete();

        $restored = $this->service->restore($student->id);

        $this->assertEquals('active', $restored->status->value);
        $this->assertNull($restored->deleted_at);
    }
}
