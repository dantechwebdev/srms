<?php

namespace App\Services;

use App\DTO\RecordAttendanceDTO;
use App\DTO\UpdateAttendanceDTO;
use App\Enums\AttendanceStatus;
use App\Exceptions\AttendanceException;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    /** Correction requests queued by the most recent record() call. */
    public int $correctionsQueued = 0;

    public function __construct(
        private readonly AcademicCalendarService $calendar,
        private readonly ?TeacherAccessService $access = null,
        private readonly ?TeacherOpsService $ops = null,
    ) {}

    private function access(): TeacherAccessService
    {
        return $this->access ?? app(TeacherAccessService::class);
    }

    private function ops(): TeacherOpsService
    {
        return $this->ops ?? app(TeacherOpsService::class);
    }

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

        $registerState = \Illuminate\Support\Facades\Schema::hasTable('attendance_register_states')
            ? (\App\Models\AttendanceRegisterState::withoutGlobalScope('level_module')
                ->where('class_id', $classId)->whereDate('date', $date)
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('attendance_register_states', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                        ->when($streamId, fn ($x) => $x->orWhere('stream_id', $streamId))))
                ->orderByRaw('stream_id IS NULL')->value('status') ?? 'open')
            : 'open';
        $schoolClosed = $class->school_level_id
            ? app(NurseryFoundationService::class)->isSchoolClosedOn((int) $class->school_level_id, $date)
            : null;

        return [
            'class'    => $class,
            'date'     => $date,
            'calendar' => $calendarInfo,
            'register_state' => $registerState,
            'school_closed' => $schoolClosed ? $schoolClosed->title : null,
            'students' => $students,
            'records'  => $existing,
            'recorded' => $existing->isNotEmpty(),
        ];
    }

    /**
     * Record a full class attendance session.
     *
     * Enforcement (all in the service, so no caller can bypass it):
     *  - authorization: admin, or the class teacher of this class;
     *  - holiday/non-school days for the class's level are refused unless
     *    the caller passes an explicit override with a reason (midterm
     *    periods are flagged on the register but not blocked: schools run
     *    exams/classes then, so blocking would be wrong);
     *  - a student cannot be marked before their enrollment date
     *    (admission_date, or their enrollment row for this class when one
     *    exists and is later);
     *  - changing an existing entry: admins apply immediately with an
     *    audit correction record; teachers queue a pending correction
     *    request and the original entry is preserved until approval.
     *
     * @throws AttendanceException
     */
    public function record(RecordAttendanceDTO $dto): Collection
    {
        $this->correctionsQueued = 0;

        if ($dto->date->isFuture()) {
            throw AttendanceException::futureDateNotAllowed();
        }

        $class = SchoolClass::with('schoolLevel')->findOrFail($dto->classId);

        if (empty($dto->entries)) {
            throw AttendanceException::classHasNoStudents($class->name);
        }

        $actor = User::find($dto->recordedBy);
        if (! $actor || ! $this->access()->canRecordAttendance($actor, $dto->classId, $dto->streamId)) {
            throw AttendanceException::unauthorized();
        }
        $isAdmin = $actor->role === UserRole::LevelAdmin;

        $dateString = $dto->date->toDateString();
        // Admin-locked register day: teachers cannot change it (even via
        // correction queue) until an admin reopens the day. Admins pass.
        if (! $isAdmin && \Illuminate\Support\Facades\Schema::hasTable('attendance_register_states')) {
            $locked = \App\Models\AttendanceRegisterState::withoutGlobalScope('level_module')
                ->where('class_id', $dto->classId)->whereDate('date', $dateString)
                ->where('status', 'locked')
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('attendance_register_states', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                        ->when($dto->streamId, fn ($x) => $x->orWhere('stream_id', $dto->streamId))))
                ->exists();
            if ($locked) {
                throw AttendanceException::registerLocked($dateString);
            }
        }
        $term = $this->calendar->termForDate($dto->date, $class->schoolLevel);
        if ($term && $class->schoolLevel) {
            $levelCalendar = $this->calendar->calendarForLevel($term, $class->schoolLevel);
            $isHoliday = in_array($dateString, $levelCalendar['holiday_dates'], true);
            if ($isHoliday && ! ($dto->allowNonSchoolDay && filled($dto->overrideReason))) {
                throw AttendanceException::holidayNotAllowed($dateString);
            }
        }
        // Calendar events marked school-closed block attendance too.
        if ($class->school_level_id) {
            $closed = app(NurseryFoundationService::class)
                ->isSchoolClosedOn((int) $class->school_level_id, $dateString);
            if ($closed && ! ($dto->allowNonSchoolDay && filled($dto->overrideReason))) {
                throw AttendanceException::holidayNotAllowed($dateString);
            }
        }

        // Integrity guard (see ResultService::saveResults for the same
        // reasoning): every submitted student must actually be in this
        // class — and stream, when one is given.
        $submittedIds = array_keys($dto->entries);
        // Active pupils, plus pupils who have since withdrawn/transferred
        // but were enrolled on the register date (historical registers
        // stay completable; dates after withdrawal are refused below).
        $students = Student::query()
            ->where('class_id', $dto->classId)
            ->when($dto->streamId, fn ($q) => $q->where('stream_id', $dto->streamId))
            ->where(fn ($q) => $q->active()
                ->orWhereHas('enrollments', fn ($e) => $e->where('class_id', $dto->classId)
                    ->where(fn ($w) => $w->whereNull('enrolled_on')->orWhereDate('enrolled_on', '<=', $dateString))
                    ->where(fn ($w) => $w->whereNull('left_on')->orWhereDate('left_on', '>=', $dateString))))
            ->whereIn('id', $submittedIds)
            ->get()
            ->keyBy('id');

        $invalid = array_values(array_diff($submittedIds, $students->keys()->all()));
        if ($invalid !== []) {
            throw AttendanceException::studentsNotInClass($invalid);
        }

        // Enrollment-date guard.
        // Earliest enrollment in this class that has already begun. A
        // future-dated rollover enrollment (next session prepared early)
        // must not block today's register for a pupil already placed.
        $enrolledOn = Enrollment::query()
            ->whereIn('student_id', $submittedIds)
            ->where('class_id', $dto->classId)
            ->whereNotNull('enrolled_on')
            ->whereDate('enrolled_on', '<=', today()->toDateString())
            ->selectRaw('student_id, MIN(enrolled_on) as enrolled_on')
            ->groupBy('student_id')
            ->pluck('enrolled_on', 'student_id');
        $beforeEnrollment = [];
        foreach ($students as $student) {
            $start = $student->admission_date?->toDateString();
            $enrollmentStart = isset($enrolledOn[$student->id])
                ? Carbon::parse($enrolledOn[$student->id])->toDateString()
                : null;
            if ($enrollmentStart && (! $start || $enrollmentStart > $start)) {
                $start = $enrollmentStart;
            }
            if ($start && $dateString < $start) {
                $beforeEnrollment[] = $student->id;
            }
        }
        if ($beforeEnrollment !== []) {
            throw AttendanceException::beforeEnrollment($beforeEnrollment, $dateString);
        }
        // Withdrawal guard: no register entries after a pupil left.
        $leftOn = Enrollment::query()
            ->whereIn('student_id', $submittedIds)
            ->where('class_id', $dto->classId)
            ->whereNotNull('left_on')
            ->selectRaw('student_id, MAX(left_on) as left_on')
            ->groupBy('student_id')
            ->pluck('left_on', 'student_id');
        $afterLeaving = [];
        foreach ($students as $student) {
            if ($student->status?->value !== 'active' && isset($leftOn[$student->id])
                && $dateString > Carbon::parse($leftOn[$student->id])->toDateString()) {
                $afterLeaving[] = $student->id;
            }
        }
        if ($afterLeaving !== []) {
            throw AttendanceException::studentsNotInClass($afterLeaving);
        }

        $termId = $term?->id;

        return DB::transaction(function () use ($dto, $termId, $actor, $isAdmin): Collection {
            $saved = collect();

            foreach ($dto->entries as $studentId => $status) {
                $remarks = $dto->remarks[$studentId] ?? null;
                $existing = Attendance::query()
                    ->where('student_id', $studentId)
                    ->whereDate('date', $dto->date->toDateString())
                    ->first();

                if ($existing && ($existing->status !== $status || ($existing->remarks ?? null) !== $remarks)) {
                    if (! $isAdmin) {
                        // Teacher change to an existing entry: queue an
                        // auditable correction, preserve the original.
                        $this->ops()->requestCorrection(
                            $actor,
                            $existing,
                            $status,
                            $remarks,
                            $dto->correctionReason ?: 'Register re-submitted with a changed entry.',
                        );
                        $this->correctionsQueued++;
                        $saved->push($existing);
                        continue;
                    }
                    $this->ops()->logAppliedCorrection(
                        $actor->id, $existing, $status, $remarks,
                        $dto->correctionReason ?: 'Register re-submitted by an admin.',
                    );
                }

                $record = Attendance::updateOrCreate(
                    [
                        'student_id' => $studentId,
                        'date'       => $dto->date->copy()->startOfDay()->toDateTimeString(),
                    ],
                    [
                        'class_id'    => $dto->classId,
                        'stream_id'   => $dto->streamId,
                        'term_id'     => $termId,
                        'recorded_by' => $dto->recordedBy,
                        'status'      => $status,
                        'remarks'     => $remarks,
                    ]
                );

                $saved->push($record);
            }

            return $saved;
        });
    }

    /**
     * Update a single attendance record.
     *
     * With a teacher actor this queues a pending correction request
     * (reason required, original preserved); the returned record is the
     * unchanged original. Admins (and legacy callers with no actor, which
     * are admin-route only) apply immediately with an audit record.
     */
    public function update(Attendance $attendance, UpdateAttendanceDTO $dto, ?int $actorId = null): Attendance
    {
        $actor = $actorId ? User::find($actorId) : null;

        if ($actor && $actor->role === UserRole::Teacher) {
            $this->ops()->requestCorrection(
                $actor,
                $attendance,
                $dto->status,
                $dto->remarks,
                $dto->reason ?: 'Correction requested by class teacher.',
            );

            return $attendance->fresh(['student', 'recordedBy']);
        }

        if ($actor && $actor->role !== UserRole::LevelAdmin) {
            throw AttendanceException::unauthorized();
        }

        return DB::transaction(function () use ($attendance, $dto, $actorId) {
            $this->ops()->logAppliedCorrection(
                $actorId, $attendance, $dto->status, $dto->remarks,
                $dto->reason ?: 'Attendance record edited by an admin.',
            );
            $attendance->update([
                'status'  => $dto->status,
                'remarks' => $dto->remarks,
            ]);

            return $attendance->fresh(['student', 'recordedBy']);
        });
    }

    /**
     * Students with repeated absences in a class over a window — flagged
     * for class-teacher / level-admin follow-up. Default threshold is
     * 3 absences in the last 30 days.
     *
     * @return array<int, array{student_id:int, name:string, admission_number:?string, absences:int, last_absent_on:?string}>
     */
    public function repeatedAbsences(int $classId, int $threshold = 3, int $windowDays = 30, ?int $streamId = null): array
    {
        $from = today()->subDays($windowDays - 1)->toDateString();

        return Attendance::query()
            ->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->where('status', AttendanceStatus::Absent)
            ->whereDate('date', '>=', $from)
            ->selectRaw('student_id, COUNT(*) as absences, MAX(date) as last_absent_on')
            ->groupBy('student_id')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->orderByDesc('absences')
            ->get()
            ->map(function ($row) {
                $student = Student::find($row->student_id);

                return [
                    'student_id'       => (int) $row->student_id,
                    'name'             => $student ? trim($student->first_name . ' ' . $student->last_name) : 'Unknown',
                    'admission_number' => $student?->admission_number,
                    'absences'         => (int) $row->absences,
                    'last_absent_on'   => $row->last_absent_on ? Carbon::parse($row->last_absent_on)->toDateString() : null,
                    'flag'             => 'repeated_absence',
                ];
            })
            ->all();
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
            'repeated_absence' => $absent >= 3,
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
                'repeated_absence' => $absent >= 3,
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
