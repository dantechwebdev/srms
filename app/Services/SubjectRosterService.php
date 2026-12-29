<?php

namespace App\Services;

use App\Models\SchoolLevel;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who is expected on a subject roster (result entry, subject-period
 * attendance, progress/submission completeness) in Secondary.
 *
 * Backfill-safe subject-enrollment enforcement (Phase 2): student
 * subject enrollments only exist from Phase 1, so a legacy class with
 * no enrollment data must keep working exactly as before.
 *
 *  - A student WITH active subject enrollments (for the relevant
 *    academic session, or session-less legacy rows) is expected only
 *    in subjects they are actively enrolled in. A dropped enrollment
 *    for the subject excludes them even if it is their only row.
 *  - A student with NO enrollment rows at all (legacy, not yet
 *    backfilled) remains expected, as before Phase 1.
 *  - Non-Secondary classes are untouched: every active student in the
 *    class/stream is expected (Primary correction / Nursery unchanged).
 */
class SubjectRosterService
{
    public function isSecondaryClass(int $classId): bool
    {
        return DB::table('school_classes')
            ->join('school_levels', 'school_levels.id', '=', 'school_classes.school_level_id')
            ->where('school_classes.id', $classId)
            ->value('school_levels.code') === SchoolLevel::SECONDARY;
    }

    /**
     * Expected students for one subject in one class/stream.
     *
     * @return Collection<int, Student>
     */
    public function expectedStudents(
        int $classId,
        ?int $streamId,
        int $subjectId,
        ?int $academicSessionId = null,
        array $columns = ['*'],
    ): Collection {
        $students = Student::query()
            ->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->active()
            ->orderBy('last_name')->orderBy('first_name')
            ->get($columns);

        if (! $this->isSecondaryClass($classId)
            || ! Schema::hasTable('student_subject_enrollments')) {
            return $students;
        }

        $ids = $students->pluck('id')->all();
        if ($ids === []) {
            return $students;
        }

        $enrollments = DB::table('student_subject_enrollments')
            ->whereIn('student_id', $ids)
            ->when($academicSessionId, fn ($q) => $q->where(
                fn ($w) => $w->where('academic_session_id', $academicSessionId)
                    ->orWhereNull('academic_session_id')))
            ->get(['student_id', 'subject_id', 'status'])
            ->groupBy('student_id');

        return $students->filter(function (Student $student) use ($enrollments, $subjectId) {
            $rows = $enrollments->get($student->id);
            if (! $rows || $rows->isEmpty()) {
                return true; // legacy: no enrollment data yet
            }
            $forSubject = $rows->firstWhere('subject_id', $subjectId);
            if ($forSubject) {
                return $forSubject->status === 'active';
            }

            // Has enrollments, but not in this subject: not expected.
            return ! $rows->contains(fn ($r) => $r->status === 'active');
        })->values();
    }

    /** @return array<int, int> */
    public function expectedStudentIds(
        int $classId,
        ?int $streamId,
        int $subjectId,
        ?int $academicSessionId = null,
    ): array {
        return $this->expectedStudents($classId, $streamId, $subjectId, $academicSessionId, ['id'])
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Governing class_subjects config row for a class/subject/stream:
     * the stream-specific row wins over the class-wide row (SS
     * combinations). Null when availability is not configured.
     */
    public function classSubjectConfig(int $classId, int $subjectId, ?int $streamId): ?object
    {
        if (! Schema::hasTable('class_subjects')) {
            return null;
        }
        $rows = DB::table('class_subjects')
            ->where('class_id', $classId)->where('subject_id', $subjectId)->get();
        if ($rows->isEmpty()) {
            return null;
        }
        if ($streamId !== null && Schema::hasColumn('class_subjects', 'stream_id')) {
            $streamRow = $rows->first(fn ($r) => (int) ($r->stream_id ?? 0) === $streamId);
            if ($streamRow) {
                return $streamRow;
            }
        }

        return $rows->first(fn ($r) => ($r->stream_id ?? null) === null) ?? $rows->first();
    }
}
