<?php

namespace App\Services;

use App\DTO\AssignSubjectToClassDTO;
use App\DTO\AssignSubjectToTeacherDTO;
use App\DTO\CreateSubjectDTO;
use App\DTO\UpdateSubjectDTO;
use App\Exceptions\SubjectException;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubjectService
{
    /**
     * All subjects with class and teacher counts.
     */
    public function list(array $filters = []): Collection
    {
        return Subject::with(['schoolLevel'])->withCount(['classes', 'teachers'])
            ->when(
                isset($filters['search']),
                fn($q) => $q->search($filters['search'])
            )
            ->when(
                isset($filters['category']),
                fn($q) => $q->byCategory(\App\Enums\SubjectCategory::from($filters['category']))
            )
            ->when(
                isset($filters['active_only']),
                fn($q) => $q->active()
            )
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    /**
     * Create a subject.
     *
     * @throws SubjectException
     */
    public function create(CreateSubjectDTO $dto): Subject
    {
        if (! SchoolLevel::active()->whereKey($dto->schoolLevelId)->exists()) {
            throw new InvalidArgumentException('Choose an active school level for this subject.');
        }

        if (Subject::where('code', $dto->code)->where('school_level_id', $dto->schoolLevelId)->where('section', $dto->section)->exists()) {
            throw SubjectException::codeExists($dto->code);
        }

        if (Subject::where('name', $dto->name)->where('school_level_id', $dto->schoolLevelId)->where('section', $dto->section)->exists()) {
            throw SubjectException::nameExists($dto->name);
        }

        if ($dto->passMark > $dto->maxMark) {
            throw SubjectException::passMmarkExceedsMax();
        }

        return Subject::create([
            'name'          => $dto->name,
            'code'          => $dto->code,
            'school_level_id' => $dto->schoolLevelId,
            'section' => $dto->section,
            'inclination' => $dto->inclination,
            'category'      => $dto->category,
            'description'   => $dto->description,
            'is_active'     => $dto->isActive,
            'is_compulsory' => $dto->isCompulsory,
            'pass_mark'     => $dto->passMark,
            'max_mark'      => $dto->maxMark,
        ]);
    }

    /**
     * Update a subject's details.
     *
     * @throws SubjectException
     */
    public function update(Subject $subject, UpdateSubjectDTO $dto): Subject
    {
        if (! SchoolLevel::active()->whereKey($dto->schoolLevelId)->exists()) {
            throw new InvalidArgumentException('Choose an active school level for this subject.');
        }

        if (Subject::where('code', $dto->code)
            ->where('school_level_id', $dto->schoolLevelId)
            ->where('section', $dto->section)
            ->where('id', '!=', $subject->id)
            ->exists()
        ) {
            throw SubjectException::codeExists($dto->code);
        }

        if (Subject::where('name', $dto->name)
            ->where('school_level_id', $dto->schoolLevelId)
            ->where('section', $dto->section)
            ->where('id', '!=', $subject->id)
            ->exists()
        ) {
            throw SubjectException::nameExists($dto->name);
        }

        if ($dto->passMark > $dto->maxMark) {
            throw SubjectException::passMmarkExceedsMax();
        }

        $subject->update([
            'name'          => $dto->name,
            'code'          => $dto->code,
            'school_level_id' => $dto->schoolLevelId,
            'section' => $dto->section,
            'inclination' => $dto->inclination,
            'category'      => $dto->category,
            'description'   => $dto->description,
            'is_active'     => $dto->isActive,
            'is_compulsory' => $dto->isCompulsory,
            'pass_mark'     => $dto->passMark,
            'max_mark'      => $dto->maxMark,
        ]);

        return $subject->fresh(['classes', 'teachers']);
    }

    /**
     * Delete a subject. Blocked if results exist.
     *
     * @throws SubjectException
     */
    public function delete(Subject $subject): void
    {
        if ($subject->results()->exists()) {
            throw SubjectException::cannotDeleteWithResults();
        }

        DB::transaction(function () use ($subject): void {
            $subject->classes()->detach();
            $subject->teachers()->detach();
            $subject->delete();
        });
    }

    /**
     * Assign a subject to a class.
     *
     * @throws SubjectException
     */
    public function assignToClass(AssignSubjectToClassDTO $dto): void
    {
        $subject = Subject::findOrFail($dto->subjectId);
        $class   = SchoolClass::findOrFail($dto->classId);

        if (($subject->school_level_id || $class->school_level_id)
            && ((int) $subject->school_level_id !== (int) $class->school_level_id || $subject->section !== $class->section)
        ) {
            throw SubjectException::levelMismatch();
        }

        if ($class->subjects()->where('subjects.id', $dto->subjectId)->exists()) {
            throw SubjectException::alreadyAssignedToClass($subject->name, $class->name);
        }

        $class->subjects()->attach($dto->subjectId);
    }

    /**
     * Remove a subject from a class.
     */
    public function removeFromClass(int $subjectId, int $classId): void
    {
        SchoolClass::findOrFail($classId)->subjects()->detach($subjectId);
    }

    /**
     * Assign a subject to a teacher (with class and optional stream scope).
     */
    public function assignToTeacher(Teacher $teacher, AssignSubjectToTeacherDTO $dto): void
    {
        $subject = Subject::findOrFail($dto->subjectId);
        $class = SchoolClass::findOrFail($dto->classId);
        if (($subject->school_level_id || $class->school_level_id)
            && ($subject->school_level_id !== $class->school_level_id || $subject->section !== $class->section)
        ) {
            throw SubjectException::levelMismatch();
        }

        // Primary correction: subject-teacher allocation is
        // Secondary-only (see TeacherEligibilityService::assignSubject).
        if (in_array($class->schoolLevel?->code,
            [\App\Models\SchoolLevel::PRIMARY, \App\Models\SchoolLevel::NURSERY], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'subject_id' => 'Nursery and Primary have no subject-teacher allocation: the class teacher of the stream teaches every subject/learning area configured for the class.',
            ]);
        }

        app(TeacherEligibilityService::class)->assertEligibleForClass($teacher, $class, $subject);

        // Allow a teacher to teach same subject in different classes (unique: teacher+subject+class)
        $exists = DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('subject_id', $dto->subjectId)
            ->where('class_id', $dto->classId)
            ->when($dto->streamId, fn($q) => $q->where('stream_id', $dto->streamId))
            ->exists();

        if ($exists) {
            return; // idempotent — silently skip duplicates
        }

        $teacher->subjects()->attach($dto->subjectId, [
            'class_id'  => $dto->classId,
            'stream_id' => $dto->streamId,
        ]);
    }

    /**
     * Remove a teacher's subject allocation.
     */
    public function removeFromTeacher(Teacher $teacher, int $subjectId, int $classId): void
    {
        DB::table('teacher_subjects')
            ->where('teacher_id', $teacher->id)
            ->where('subject_id', $subjectId)
            ->where('class_id', $classId)
            ->delete();
    }

    /**
     * All active subjects formatted for dropdowns.
     */
    public function forSelect(): Collection
    {
        return Subject::active()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'category', 'school_level_id', 'section']);
    }

    /**
     * Subjects assigned to a specific class.
     */
    public function forClass(int $classId): Collection
    {
        return SchoolClass::findOrFail($classId)
            ->subjects()
            ->orderBy('name')
            ->get();
    }
}
