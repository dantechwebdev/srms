<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Object-level authorization for teachers.
 *
 * Route middleware (`role:teacher`) only proves the caller is *a* teacher.
 * It says nothing about *which* classes and subjects that teacher may act
 * on — and "a teacher assigned to Class A must not be able to edit
 * Class B" is exactly the kind of rule that fails silently if it is only
 * enforced by hiding links in the UI. Every teacher-facing write goes
 * through this service, from the Form Request's authorize() method, so a
 * hand-crafted request for another class is rejected with a 403 before any
 * business logic runs.
 *
 * The two authorities come from two different assignment tables and are
 * deliberately not interchangeable:
 *
 *  - ATTENDANCE belongs to the class teacher: a teacher may take the
 *    register for a class only when their `teacher_classes` row has
 *    `is_class_teacher = true`. Teaching a subject in a class does not
 *    grant register authority over it.
 *
 *  - RESULT ENTRY belongs to the subject teacher: a teacher may enter
 *    scores only for a subject they are assigned to teach in that class
 *    (`teacher_subjects`). A row with no stream covers the whole class; a
 *    row naming a stream covers only that stream, so a teacher who takes
 *    "Physics for SS2 Science" cannot enter Physics scores for SS2 Arts.
 *
 * Admins pass every check. Inactive teachers pass none.
 */
class TeacherAccessService
{
    /** @var array<int, Teacher|null> per-request memo of user id => teacher */
    private array $teacherCache = [];

    public function teacherFor(User $user): ?Teacher
    {
        if ($user->role !== UserRole::Teacher) {
            return null;
        }

        return $this->teacherCache[$user->id] ??= Teacher::query()
            ->where('user_id', $user->id)
            ->active()
            ->first();
    }

    /**
     * A teacher may view a student when assigned to that class, or when
     * assigned to teach a subject for the student's class/stream. A
     * stream-specific subject assignment never grants access to another
     * stream's student records.
     */
    public function canViewStudent(User $user, Student $student): bool
    {
        if ($user->role === UserRole::LevelAdmin) {
            return (int) $user->school_level_id === (int) $student->school_level_id;
        }

        $teacher = $this->teacherFor($user);

        if (! $teacher || ! $student->class_id) {
            return false;
        }

        $classAssignment = DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)
            ->where('class_id', $student->class_id)
            ->where('is_class_teacher', true)
            ->exists();

        if ($classAssignment) {
            return true;
        }

        return DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('class_id', $student->class_id)
            ->where(function ($query) use ($student): void {
                $query->whereNull('stream_id');

                if ($student->stream_id !== null) {
                    $query->orWhere('stream_id', $student->stream_id);
                }
            })
            ->exists();
    }

    // ── Attendance ───────────────────────────────────────────────────────

    public function canRecordAttendance(User $user, int $classId): bool
    {
        if ($user->role === UserRole::LevelAdmin) {
            return \App\Models\SchoolClass::withoutGlobalScope('level_module')
                ->whereKey($classId)
                ->where('school_level_id', $user->school_level_id)
                ->exists();
        }

        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return false;
        }

        return DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)
            ->where('class_id', $classId)
            ->where('is_class_teacher', true)
            ->exists();
    }

    /**
     * IDs of the classes this user may take the register for.
     * Admins are not enumerated here — callers list all classes for them.
     *
     * @return Collection<int, int>
     */
    public function attendanceClassIds(User $user): Collection
    {
        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return collect();
        }

        return DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)
            ->where('is_class_teacher', true)
            ->pluck('class_id')
            ->map(fn ($id) => (int) $id);
    }

    // ── Result entry ─────────────────────────────────────────────────────

    public function canEnterResults(User $user, ExamSession $session, int $subjectId, ?int $streamId): bool
    {
        if ($user->role === UserRole::LevelAdmin) {
            return (int) $user->school_level_id === (int) $session->class?->school_level_id;
        }

        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return false;
        }

        return DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('subject_id', $subjectId)
            ->where('class_id', $session->class_id)
            ->where(function ($q) use ($streamId) {
                // A whole-class assignment (no stream) covers every stream.
                $q->whereNull('stream_id');

                // A stream-specific assignment only covers that stream —
                // and can never cover a whole-class (streamless) entry.
                if ($streamId !== null) {
                    $q->orWhere('stream_id', $streamId);
                }
            })
            ->exists();
    }

    /**
     * The (subject, stream) combinations this user may enter results for
     * in a given class — used to build the teacher's entry-sheet picker so
     * the UI only ever offers what the server would actually accept.
     *
     * @return Collection<int, object{subject_id:int, stream_id:int|null}>
     */
    public function resultAssignmentsForClass(User $user, int $classId): Collection
    {
        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return collect();
        }

        return DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('class_id', $classId)
            ->get(['subject_id', 'stream_id']);
    }

    /**
     * Exam sessions in classes where this user teaches at least one
     * subject — the sessions worth showing them on their results page.
     *
     * @return Collection<int, ExamSession>
     */
    public function resultSessionsFor(User $user): Collection
    {
        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return collect();
        }

        $classIds = DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->pluck('class_id')
            ->unique()
            ->values();

        return ExamSession::query()
            ->with('class')
            ->whereIn('class_id', $classIds)
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();
    }
}
