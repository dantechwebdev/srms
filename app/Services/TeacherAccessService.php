<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
 * Authorities by module:
 *
 *  - ATTENDANCE belongs to the class teacher: a teacher may take the
 *    register for a class only when their `teacher_classes` row has
 *    `is_class_teacher = true`.
 *
 *  - PRIMARY result entry belongs to the class teacher of the stream:
 *    one class teacher per stream teaches ALL subjects configured for
 *    that stream. Authorization = Primary module + assigned stream +
 *    active class-teacher assignment + subject configured (offered) for
 *    the class. A `teacher_subjects` row never grants Primary access —
 *    the shared subject-allocation table is Secondary-only.
 *
 *  - SECONDARY (and Nursery, unchanged) result entry belongs to the
 *    subject teacher (`teacher_subjects`): a row with no stream covers
 *    the whole class; a row naming a stream covers only that stream.
 *
 * Admins pass every check within their own module. Inactive teachers
 * (any lifecycle status other than active) pass none.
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

    /** Module code owning a class, or null for legacy/unscoped classes. */
    public function classLevelCode(int $classId): ?string
    {
        return DB::table('school_classes')
            ->join('school_levels', 'school_levels.id', '=', 'school_classes.school_level_id')
            ->where('school_classes.id', $classId)
            ->value('school_levels.code');
    }

    public function isPrimaryClass(int $classId): bool
    {
        return $this->classLevelCode($classId) === SchoolLevel::PRIMARY;
    }

    /**
     * Active class-teacher assignment for a class/stream. A class-wide
     * row (stream_id null) covers every stream; a stream row covers only
     * that stream and never a whole-class (streamless) action.
     */
    public function isClassTeacherFor(Teacher $teacher, int $classId, ?int $streamId): bool
    {
        return DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)
            ->where('class_id', $classId)
            ->where('is_class_teacher', true)
            ->where(function ($q) use ($streamId) {
                $q->whereNull('stream_id');
                if ($streamId !== null && Schema::hasColumn('teacher_classes', 'stream_id')) {
                    $q->orWhere('stream_id', $streamId);
                }
            })
            ->exists();
    }

    /** Subject configured (offered) for a class in the shared catalogue. */
    public function subjectConfiguredForClass(int $classId, int $subjectId): bool
    {
        return DB::table('class_subjects')
            ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
            ->where('class_subjects.class_id', $classId)
            ->where('class_subjects.subject_id', $subjectId)
            ->where('subjects.is_active', true)
            ->whereNull('subjects.deleted_at')
            ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                fn ($q) => $q->where('class_subjects.is_offered', true))
            ->exists();
    }

    /**
     * A teacher may view a student when they are the class teacher of the
     * student's class/stream. Outside Primary, a subject assignment for
     * the student's class/stream also grants view (Secondary/Nursery,
     * unchanged); in Primary a subject-allocation row grants nothing.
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

        if ($this->isClassTeacherFor($teacher, (int) $student->class_id,
            $student->stream_id !== null ? (int) $student->stream_id : null)) {
            return true;
        }

        if ($this->isPrimaryClass((int) $student->class_id)) {
            return false;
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

    /**
     * Register authority is stream-exact: a stream class teacher may
     * mark only their stream (never the whole class, never another
     * arm); a class-wide class teacher (stream null) may mark the
     * whole class or any one stream. $streamId null therefore means
     * a whole-class register and requires the class-wide row.
     */
    public function canRecordAttendance(User $user, int $classId, ?int $streamId = null): bool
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

        return $this->isClassTeacherFor($teacher, $classId, $streamId);
    }

    /** Class teacher of the class in any scope (class-wide or a stream). */
    public function isClassTeacherOfClass(User $user, int $classId): bool
    {
        if ($user->role === UserRole::LevelAdmin) {
            return $this->canRecordAttendance($user, $classId);
        }
        $teacher = $this->teacherFor($user);

        return $teacher && DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)->where('class_id', $classId)
            ->where('is_class_teacher', true)->exists();
    }

    /**
     * The (class, stream) pairs this teacher is class teacher of —
     * stream null = class-wide. Primary workspace scope.
     *
     * @return Collection<int, object{class_id:int, stream_id:int|null}>
     */
    public function classTeacherAssignments(User $user): Collection
    {
        $teacher = $this->teacherFor($user);
        if (! $teacher) {
            return collect();
        }

        return DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)
            ->where('is_class_teacher', true)
            ->get(['class_id', 'stream_id'])
            ->map(fn ($r) => (object) [
                'class_id' => (int) $r->class_id,
                'stream_id' => $r->stream_id !== null ? (int) $r->stream_id : null,
            ]);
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

        if (! $teacher || ! $session->class_id) {
            return false;
        }

        if ($this->isPrimaryClass((int) $session->class_id)) {
            // Primary correction: class teacher of the stream + subject
            // configured for the class. No subject-teacher record is
            // consulted, and a stale one grants nothing.
            return $this->isClassTeacherFor($teacher, (int) $session->class_id, $streamId)
                && $this->subjectConfiguredForClass((int) $session->class_id, $subjectId);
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
     * Primary: every subject configured for the class, for each stream
     * the teacher is class teacher of (class-wide row = streamless entry
     * covering the whole class). Other modules: subject assignments.
     *
     * @return Collection<int, object{subject_id:int, stream_id:int|null}>
     */
    public function resultAssignmentsForClass(User $user, int $classId): Collection
    {
        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return collect();
        }

        if ($this->isPrimaryClass($classId)) {
            $streams = DB::table('teacher_classes')
                ->where('teacher_id', $teacher->id)
                ->where('class_id', $classId)
                ->where('is_class_teacher', true)
                ->pluck('stream_id');
            if ($streams->isEmpty()) {
                return collect();
            }
            $subjects = DB::table('class_subjects')
                ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
                ->where('class_subjects.class_id', $classId)
                ->where('subjects.is_active', true)
                ->whereNull('subjects.deleted_at')
                ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                    fn ($q) => $q->where('class_subjects.is_offered', true))
                ->when(Schema::hasColumn('class_subjects', 'report_order'),
                    fn ($q) => $q->orderBy('class_subjects.report_order'))
                ->pluck('class_subjects.subject_id');

            return $streams->unique()->flatMap(fn ($streamId) => $subjects->map(
                fn ($subjectId) => (object) [
                    'subject_id' => (int) $subjectId,
                    'stream_id' => $streamId !== null ? (int) $streamId : null,
                ]))->values();
        }

        return DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('class_id', $classId)
            ->get(['subject_id', 'stream_id']);
    }

    /**
     * Exam sessions worth showing this teacher on their results page:
     * Primary classes they are class teacher of, plus (other modules)
     * classes where they hold a subject assignment.
     *
     * @return Collection<int, ExamSession>
     */
    public function resultSessionsFor(User $user): Collection
    {
        $teacher = $this->teacherFor($user);

        if (! $teacher) {
            return collect();
        }

        $primaryClassIds = DB::table('teacher_classes')
            ->join('school_classes', 'school_classes.id', '=', 'teacher_classes.class_id')
            ->join('school_levels', 'school_levels.id', '=', 'school_classes.school_level_id')
            ->where('teacher_classes.teacher_id', $teacher->id)
            ->where('teacher_classes.is_class_teacher', true)
            ->where('school_levels.code', SchoolLevel::PRIMARY)
            ->pluck('teacher_classes.class_id');

        $subjectClassIds = DB::table('teacher_subjects')
            ->join('school_classes', 'school_classes.id', '=', 'teacher_subjects.class_id')
            ->leftJoin('school_levels', 'school_levels.id', '=', 'school_classes.school_level_id')
            ->where('teacher_subjects.teacher_id', $teacher->id)
            // Subject allocations never surface Primary classes.
            ->where(fn ($q) => $q->whereNull('school_levels.code')
                ->orWhere('school_levels.code', '!=', SchoolLevel::PRIMARY))
            ->pluck('teacher_subjects.class_id');

        $classIds = $primaryClassIds->merge($subjectClassIds)->unique()->values();

        return ExamSession::query()
            ->with('class')
            ->whereIn('class_id', $classIds)
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();
    }
}
