<?php

namespace Tests\Unit\Services;

use App\DTO\RecordAttendanceDTO;
use App\DTO\UpdateAttendanceDTO;
use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Exceptions\AttendanceException;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceService $service;

    private User $recorder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AttendanceService::class);
        $this->recorder = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
            'force_password_change' => false,
        ]);
    }

    private function makeClass(): SchoolClass
    {
        return SchoolClass::factory()->create();
    }

    private function makeStudents(SchoolClass $class, int $n = 3): \Illuminate\Database\Eloquent\Collection
    {
        return Student::factory()->count($n)->create([
            'class_id' => $class->id,
            'status'   => 'active',
        ]);
    }

    private function makeDTO(SchoolClass $class, array $students, Carbon $date, array $statusOverride = []): RecordAttendanceDTO
    {
        $entries = [];
        foreach ($students as $s) {
            $entries[$s->id] = $statusOverride[$s->id] ?? AttendanceStatus::Present;
        }

        return new RecordAttendanceDTO(
            classId:    $class->id,
            streamId:   null,
            date:       $date,
            recordedBy: $this->recorder->id,
            entries:    $entries,
            remarks:    [],
        );
    }

    public function test_record_creates_attendance_for_all_students(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class, 4);
        $dto      = $this->makeDTO($class, $students->all(), Carbon::today());

        $saved = $this->service->record($dto);

        $this->assertCount(4, $saved);
        $this->assertEquals(4, Attendance::where('class_id', $class->id)->count());
    }

    public function test_record_second_time_updates_not_duplicates(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class, 2);

        $this->service->record($this->makeDTO($class, $students->all(), Carbon::today()));
        $this->service->record($this->makeDTO($class, $students->all(), Carbon::today(),
            [$students[0]->id => AttendanceStatus::Absent]));

        $this->assertEquals(2, Attendance::where('class_id', $class->id)->count());
        $this->assertDatabaseHas('attendances', [
            'student_id' => $students[0]->id,
            'status'     => AttendanceStatus::Absent,
        ]);
    }

    public function test_future_date_throws(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class, 1);

        $this->expectException(AttendanceException::class);
        $this->service->record($this->makeDTO($class, $students->all(), Carbon::tomorrow()));
    }

    public function test_empty_entries_throws(): void
    {
        $class = $this->makeClass();

        $this->expectException(AttendanceException::class);
        $this->service->record(new RecordAttendanceDTO(
            classId:    $class->id,
            streamId:   null,
            date:       Carbon::today(),
            recordedBy: $this->recorder->id,
            entries:    [],
            remarks:    [],
        ));
    }

    public function test_update_changes_status_and_remarks(): void
    {
        $class      = $this->makeClass();
        $student    = $this->makeStudents($class, 1)->first();
        $attendance = Attendance::create([
            'student_id' => $student->id,
            'class_id'   => $class->id,
            'date'       => today()->toDateString(),
            'status'     => AttendanceStatus::Present,
        ]);

        $updated = $this->service->update(
            $attendance,
            new UpdateAttendanceDTO(AttendanceStatus::Absent, 'Sick')
        );

        $this->assertEquals(AttendanceStatus::Absent, $updated->status);
        $this->assertEquals('Sick', $updated->remarks);
    }

    public function test_student_summary_calculates_percentage(): void
    {
        $class   = $this->makeClass();
        $student = $this->makeStudents($class, 1)->first();

        $statuses = [
            AttendanceStatus::Present,
            AttendanceStatus::Present,
            AttendanceStatus::Present,
            AttendanceStatus::Absent,
        ];

        foreach ($statuses as $i => $status) {
            Attendance::create([
                'student_id' => $student->id,
                'class_id'   => $class->id,
                'date'       => now()->subDays($i)->toDateString(),
                'status'     => $status,
            ]);
        }

        $summary = $this->service->studentSummary(
            $student->id,
            now()->subDays(10)->toDateString(),
            now()->toDateString(),
        );

        $this->assertEquals(4, $summary['total']);
        $this->assertEquals(3, $summary['present']);
        $this->assertEquals(1, $summary['absent']);
        $this->assertEquals(75.0, $summary['percentage']);
    }

    public function test_late_counts_as_present_for_percentage(): void
    {
        $class   = $this->makeClass();
        $student = $this->makeStudents($class, 1)->first();

        Attendance::create([
            'student_id' => $student->id,
            'class_id'   => $class->id,
            'date'       => today()->toDateString(),
            'status'     => AttendanceStatus::Late,
        ]);

        $summary = $this->service->studentSummary(
            $student->id,
            today()->toDateString(),
            today()->toDateString(),
        );

        $this->assertEquals(100.0, $summary['percentage']);
    }

    public function test_is_recorded_returns_correct_bool(): void
    {
        $class   = $this->makeClass();
        $student = $this->makeStudents($class, 1)->first();
        $date    = today()->toDateString();

        $this->assertFalse($this->service->isRecorded($class->id, $date));

        Attendance::create([
            'student_id' => $student->id,
            'class_id'   => $class->id,
            'date'       => $date,
            'status'     => AttendanceStatus::Present,
        ]);

        $this->assertTrue($this->service->isRecorded($class->id, $date));
    }

    public function test_class_summary_returns_per_student_rows(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class, 3);

        foreach ($students as $s) {
            Attendance::create([
                'student_id' => $s->id,
                'class_id'   => $class->id,
                'date'       => today()->toDateString(),
                'status'     => AttendanceStatus::Present,
            ]);
        }

        $summary = $this->service->classSummary(
            $class->id,
            today()->toDateString(),
            today()->toDateString(),
        );

        $this->assertCount(3, $summary['rows']);
        $this->assertEquals(1, $summary['school_days']);
    }
}
