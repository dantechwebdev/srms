<?php

namespace App\Services;

use App\DTO\RecordAttendanceDTO;
use App\DTO\UpdateAttendanceDTO;
use App\Enums\AttendanceStatus;
use App\Exceptions\AttendanceException;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function __construct(
        private readonly AcademicCalendarService $calendar,
    ) {}

    /**
     * Get the attendance register for a class on a given date.
     * Returns all active students with their attendance record if it exists.
     */
    public function getRegister(int $classId, string $date, ?int $streamId = null): array
    {
        $class = SchoolClass::with(['streams', 'schoolLevel'])->findOrFail($classId);
        $term = $this->calendar->termForDate($date, $class->schoolLevel);
        $levelCalendar = $term && $class->schoolLevel
            ? $this->calendar->calendarForLevel($term, $class->schoolLevel)
            : null;
        $calendarInfo = $levelCalendar ? [
            'term_name' => $term->name,
            'is_holiday' => in_array(Carbon::parse($date)->toDateString(), $levelCalendar['holiday_dates'], true),
            'midterm_start_date' => $levelCalendar['midterm_start_date'],
            'midterm_end_date' => $levelCalendar['midterm_end_date'],
            'is_midterm' => $levelCalendar['midterm_start_date'] && $levelCalendar['midterm_end_date']
                && $date >= $levelCalendar['midterm_start_date'] && $date <= $levelCalendar['midterm_end_date'],
        ] : null;

        $students = Student::where('class_id', $classId)
            ->when($streamId, fn($q) => $q->where('stream_id', $streamId))
            ->active()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $existing = Attendance::where('class_id', $classId)
            ->when($streamId, fn($q) => $q->where('stream_id', $streamId))
            ->whereDate('date', $date)
            ->get()
            ->keyBy('student_id');

        return [
            'class'    => $class,
            'date'     => $date,
            'calendar' => $calendarInfo,
            'students' => $students,
            'records'  => $existing,
            'recorded' => $existing->isNotEmpty(),
        ];
    }

    /**
     * Record or overwrite a full class attendance session.
     *
     * @throws AttendanceException
     */
    public function record(RecordAttendanceDTO $dto): Collection
    {
        if ($dto->date->isFuture()) {
            throw AttendanceException::futureDateNotAllowed();
        }

        $class = SchoolClass::with('schoolLevel')->findOrFail($dto->classId);

        if (empty($dto->entries)) {
            throw AttendanceException::classHasNoStudents($class->name);
        }

        // Integrity guard (see ResultService::saveResults for the same
        // reasoning): every submitted student must actually be in this
        // class — and stream, when one is given. Without this, the
        // client-supplied class_id was stored against any student ID
        // submitted, which is an object-level authorization hole as soon
        // as anyone other than an admin can record attendance.
        $submittedIds = array_keys($dto->entries);
        $validIds = Student::query()
            ->where('class_id', $dto->classId)
            ->when($dto->streamId, fn ($q) => $q->where('stream_id', $dto->streamId))
            ->active()
            ->whereIn('id', $submittedIds)
            ->pluck('id')
            ->all();

        $invalid = array_values(array_diff($submittedIds, $validIds));
        if ($invalid !== []) {
            throw AttendanceException::studentsNotInClass($invalid);
        }

        // Stamp the term this date falls in so attendance can be reported
        // per term/session (null only if no terms are configured at all).
        $termId = $this->calendar->termForDate($dto->date, $class->schoolLevel)?->id;

        return DB::transaction(function () use ($dto, $termId): Collection {
            $saved = collect();

            foreach ($dto->entries as $studentId => $status) {
                $record = Attendance::updateOrCreate(
                    [
                        // The database guarantees one attendance record per
                        // student per day, regardless of class/stream.
                        'student_id' => $studentId,
                        'date'       => $dto->date->copy()->startOfDay()->toDateTimeString(),
                    ],
                    [
                        'class_id'    => $dto->classId,
                        'stream_id'   => $dto->streamId,
                        'term_id'     => $termId,
                        'recorded_by' => $dto->recordedBy,
                        'status'      => $status,
                        'remarks'     => $dto->remarks[$studentId] ?? null,
                    ]
                );

                $saved->push($record);
            }

            return $saved;
        });
    }

    /**
     * Update a single attendance record.
     */
    public function update(Attendance $attendance, UpdateAttendanceDTO $dto): Attendance
    {
        $attendance->update([
            'status'  => $dto->status,
            'remarks' => $dto->remarks,
        ]);

        return $attendance->fresh(['student', 'recordedBy']);
    }

    /**
     * Student attendance summary over a date range.
     * Returns counts and percentage.
     */
    public function studentSummary(int $studentId, string $from, string $to): array
    {
        $records = Attendance::forStudent($studentId)
            ->dateRange($from, $to)
            ->get();

        $total   = $records->count();
        $present = $records->filter(fn($r) => $r->status->countsAsPresent())->count();
        $absent  = $records->where('status', AttendanceStatus::Absent)->count();
        $late    = $records->where('status', AttendanceStatus::Late)->count();
        $excused = $records->where('status', AttendanceStatus::Excused)->count();

        return [
            'total'      => $total,
            'present'    => $present,
            'absent'     => $absent,
            'late'       => $late,
            'excused'    => $excused,
            'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : 0,
            'records'    => $records->load('class'),
        ];
    }

    /**
     * Class-level attendance summary for a given date range.
     * Returns per-student breakdown.
     */
    public function classSummary(int $classId, string $from, string $to, ?int $streamId = null): array
    {
        $students = Student::where('class_id', $classId)
            ->when($streamId, fn($q) => $q->where('stream_id', $streamId))
            ->active()
            ->with(['attendances' => fn($q) => $q->dateRange($from, $to)])
            ->orderBy('last_name')
            ->get();

        $schoolDays = Attendance::where('class_id', $classId)
            ->when($streamId, fn($q) => $q->where('stream_id', $streamId))
            ->dateRange($from, $to)
            ->distinct()
            ->count('date');

        $rows = $students->map(function ($student) use ($schoolDays) {
            $records = $student->attendances;
            $present = $records->filter(fn($r) => $r->status->countsAsPresent())->count();
            $absent  = $records->where('status', AttendanceStatus::Absent)->count();
            $late    = $records->where('status', AttendanceStatus::Late)->count();
            $excused = $records->where('status', AttendanceStatus::Excused)->count();
            $total   = $records->count();

            return [
                'student'    => $student,
                'present'    => $present,
                'absent'     => $absent,
                'late'       => $late,
                'excused'    => $excused,
                'total'      => $total,
                'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : 0,
            ];
        });

        return [
            'rows'        => $rows,
            'school_days' => $schoolDays,
            'from'        => $from,
            'to'          => $to,
        ];
    }

    /**
     * Daily attendance counts for a class — for dashboard charts.
     */
    public function dailyTotals(int $classId, string $from, string $to): Collection
    {
        return Attendance::where('class_id', $classId)
            ->dateRange($from, $to)
            ->selectRaw('date, status, COUNT(*) as count')
            ->groupBy('date', 'status')
            ->orderBy('date')
            ->get();
    }

    /**
     * Check whether attendance has been taken for a class on a date.
     */
    public function isRecorded(int $classId, string $date, ?int $streamId = null): bool
    {
        return Attendance::where('class_id', $classId)
            ->when($streamId, fn($q) => $q->where('stream_id', $streamId))
            ->whereDate('date', $date)
            ->exists();
    }
}
