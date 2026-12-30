<?php

namespace App\Services;

use App\Enums\TeacherStatus;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherEligibilityService
{
    /**
     * Replace a teacher's persistent qualifications. This is deliberately
     * separate from session assignments and never creates another Teacher.
     *
     * Expected levels format:
     * [['school_level_id' => 1, 'sections' => ['junior', 'senior']]]
     */
    public function syncEligibility(Teacher $teacher, array $levels, array $subjectIds = []): void
    {
        // A teacher belongs to exactly one module. Eligibility may
        // cover sections of that module (Secondary: JSS, SSS or both)
        // but never another level.
        $distinctLevels = collect($levels)->pluck('school_level_id')->map(fn ($id) => (int) $id)->unique();
        if ($distinctLevels->count() > 1) {
            throw ValidationException::withMessages([
                'eligibility' => 'A teacher belongs to exactly one school level. '
                    .'Secondary teachers may cover Junior, Senior, or both sections of Secondary.',
            ]);
        }
        if ($teacher->school_level_id && $distinctLevels->isNotEmpty()
            && (int) $distinctLevels->first() !== (int) $teacher->school_level_id) {
            throw ValidationException::withMessages([
                'eligibility' => 'This teacher belongs to another school-level module and cannot be made eligible here.',
            ]);
        }

        DB::transaction(function () use ($teacher, $levels, $subjectIds): void {
            $levelRows = [];

            foreach ($levels as $entry) {
                $level = SchoolLevel::active()->findOrFail((int) $entry['school_level_id']);
                $sections = array_values(array_unique($entry['sections'] ?? []));

                if ($level->code === SchoolLevel::SECONDARY) {
                    if ($sections === [] || array_diff($sections, ['junior', 'senior']) !== []) {
                        throw ValidationException::withMessages([
                            'eligibility' => 'Secondary teachers must be explicitly marked Junior, Senior, or both.',
                        ]);
                    }
                } else {
                    if ($sections !== []) {
                        throw ValidationException::withMessages([
                            'eligibility' => 'Only Secondary eligibility can specify Junior or Senior sections.',
                        ]);
                    }
                    $sections = ['general'];
                }

                foreach ($sections as $section) {
                    $levelRows[] = [
                        'teacher_id' => $teacher->id,
                        'school_level_id' => $level->id,
                        'section' => $section,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            $validSubjects = Subject::query()
                ->whereIn('id', $subjectIds)
                ->where('is_active', true)
                ->get();

            if ($validSubjects->count() !== count(array_unique($subjectIds))) {
                throw ValidationException::withMessages([
                    'subject_ids' => 'One or more selected subjects are unavailable.',
                ]);
            }

            foreach ($validSubjects as $subject) {
                $eligible = collect($levelRows)->contains(function (array $row) use ($subject): bool {
                    return (int) $row['school_level_id'] === (int) $subject->school_level_id
                        && ($row['section'] === ($subject->section ?: 'general'));
                });

                if (! $eligible) {
                    throw ValidationException::withMessages([
                        'subject_ids' => "{$subject->name} is outside the teacher's level and section eligibility.",
                    ]);
                }
            }

            $activeAssignments = TeacherAssignment::query()
                ->with(['schoolClass:id,school_level_id,section', 'subject:id,school_level_id,section'])
                ->where('teacher_id', $teacher->id)
                ->where('is_active', true)
                ->get();

            foreach ($activeAssignments as $assignment) {
                $class = $assignment->schoolClass;
                $classSection = $class?->section ?: 'general';
                $stillLevelEligible = collect($levelRows)->contains(fn (array $row): bool =>
                    (int) $row['school_level_id'] === (int) $class?->school_level_id
                    && $row['section'] === $classSection
                );

                if (! $stillLevelEligible) {
                    throw ValidationException::withMessages([
                        'eligibility' => 'End or reassign this teacher’s active class/session allocations before removing the level or section qualification they depend on.',
                    ]);
                }

                if ($assignment->assignment_type === 'subject'
                    && ! in_array((int) $assignment->subject_id, array_map('intval', array_unique($subjectIds)), true)
                ) {
                    throw ValidationException::withMessages([
                        'subject_ids' => 'End or reassign this teacher’s active subject allocations before removing a subject qualification.',
                    ]);
                }
            }

            DB::table('teacher_level_eligibilities')->where('teacher_id', $teacher->id)->delete();
            if ($levelRows !== []) {
                DB::table('teacher_level_eligibilities')->insert($levelRows);
            }

            DB::table('teacher_subject_eligibilities')->where('teacher_id', $teacher->id)->delete();
            foreach (array_unique($subjectIds) as $subjectId) {
                DB::table('teacher_subject_eligibilities')->insert([
                    'teacher_id' => $teacher->id,
                    'subject_id' => $subjectId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function assertEligibleForClass(Teacher $teacher, SchoolClass $class, ?Subject $subject = null): void
    {
        if ($teacher->status !== TeacherStatus::Active || $teacher->trashed()) {
            throw ValidationException::withMessages([
                'teacher_id' => 'Only active teachers can receive new teaching assignments.',
            ]);
        }

        $levelId = (int) $class->school_level_id;
        $section = $class->section ?: 'general';

        if ($teacher->school_level_id && (int) $teacher->school_level_id !== $levelId) {
            throw ValidationException::withMessages([
                'teacher_id' => 'This teacher belongs to another school-level module.',
            ]);
        }

        $eligible = DB::table('teacher_level_eligibilities')
            ->where('teacher_id', $teacher->id)
            ->where('school_level_id', $levelId)
            ->where('section', $section)
            ->exists();

        if (! $eligible) {
            throw ValidationException::withMessages([
                'teacher_id' => 'This teacher is not eligible to teach the selected school level or section.',
            ]);
        }

        if ($subject !== null) {
            if ((int) $subject->school_level_id !== $levelId || ($subject->section ?: 'general') !== $section) {
                throw ValidationException::withMessages([
                    'subject_id' => 'The subject does not belong to this class level and section.',
                ]);
            }

            // Secondary: a subject is offered when it is in the class
            // curriculum or inherited by any placement's inclination.
            $offered = $class->subjects()->where('subjects.id', $subject->id)->exists();
            if (! $offered) {
                $roster = app(SubjectRosterService::class);
                if ($roster->isSecondaryClass((int) $class->id)) {
                    $streamIds = Stream::withoutGlobalScope('level_module')
                        ->where('class_id', $class->id)->where('is_active', true)
                        ->pluck('id');
                    $offered = ($roster->subjectApplicable(
                            (int) $class->id, null, (int) $subject->id)
                        && $roster->curriculum((int) $class->id, null) !== [])
                        || $streamIds->contains(fn ($streamId) => $roster
                            ->subjectApplicable((int) $class->id, (int) $streamId, (int) $subject->id)
                            && $roster->curriculum((int) $class->id, (int) $streamId) !== []);
                }
            }
            if (! $offered) {
                throw ValidationException::withMessages([
                    'subject_id' => 'This subject is not offered to the selected class.',
                ]);
            }

            if (! DB::table('teacher_subject_eligibilities')
                ->where('teacher_id', $teacher->id)
                ->where('subject_id', $subject->id)
                ->exists()
            ) {
                throw ValidationException::withMessages([
                    'subject_id' => 'This teacher is not qualified or approved to teach the selected subject.',
                ]);
            }
        }
    }

    public function assignSubject(
        Teacher $teacher,
        SchoolClass $class,
        Subject $subject,
        AcademicSession $session,
        ?int $streamId = null,
        ?int $termId = null,
    ): TeacherAssignment {
        // Primary correction: one class teacher per stream teaches ALL
        // configured subjects. Subject-teacher allocation is
        // Secondary-only; Primary admins appoint class teachers instead.
        if (in_array($class->schoolLevel?->code,
            [\App\Models\SchoolLevel::PRIMARY, \App\Models\SchoolLevel::NURSERY], true)) {
            throw ValidationException::withMessages([
                'subject_id' => 'Nursery and Primary have no subject-teacher allocation: the class teacher of the stream teaches every subject/learning area configured for the class.',
            ]);
        }
        $this->assertEligibleForClass($teacher, $class, $subject);
        $this->assertPeriodBelongsToSession($session, $termId);
        $this->assertStreamBelongsToClass($class, $streamId);

        return DB::transaction(function () use ($teacher, $class, $subject, $session, $streamId, $termId): TeacherAssignment {
            SchoolClass::query()->whereKey($class->id)->lockForUpdate()->firstOrFail();

            // Secondary conflict rule: one subject teacher per placement
            // (class+stream, class-wide overlaps streams) per overlapping
            // period. End the existing allocation first to reassign.
            $conflict = TeacherAssignment::query()
                ->where('academic_session_id', $session->id)
                ->where('class_id', $class->id)
                ->where('subject_id', $subject->id)
                ->where('assignment_type', 'subject')
                ->where('is_active', true)
                ->where('teacher_id', '!=', $teacher->id)
                ->where(fn ($q) => $q->whereNull('stream_id')
                    ->when($streamId, fn ($w) => $w->orWhere('stream_id', $streamId))
                    ->when($streamId === null, fn ($w) => $w->orWhereNotNull('stream_id')))
                ->where(fn ($q) => $q->whereNull('term_id')
                    ->when($termId, fn ($w) => $w->orWhere('term_id', $termId))
                    ->when($termId === null, fn ($w) => $w->orWhereNotNull('term_id')))
                ->exists();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'teacher_id' => 'Another teacher already holds this subject for this class placement in the selected period. End that allocation first.',
                ]);
            }

            $assignment = TeacherAssignment::updateOrCreate([
                'academic_session_id' => $session->id,
                'term_id' => $termId,
                'teacher_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
                'stream_id' => $streamId,
                'assignment_type' => 'subject',
            ], ['is_active' => true]);

            // Keep the existing teacher portal's operational allocation in sync.
            $legacyQuery = DB::table('teacher_subjects')
                ->where('teacher_id', $teacher->id)
                ->where('subject_id', $subject->id)
                ->where('class_id', $class->id);
            $streamId === null ? $legacyQuery->whereNull('stream_id') : $legacyQuery->where('stream_id', $streamId);

            if (! $legacyQuery->exists()) {
                DB::table('teacher_subjects')->insert([
                    'teacher_id' => $teacher->id,
                    'subject_id' => $subject->id,
                    'class_id' => $class->id,
                    'stream_id' => $streamId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // The existing teacher dashboard and object-level access use
            // teacher_classes as the teacher's class-membership projection.
            // Add membership without ever demoting an existing Class Teacher.
            $teacherClass = DB::table('teacher_classes')
                ->where('teacher_id', $teacher->id)
                ->where('class_id', $class->id)
                ->first();

            if (! $teacherClass) {
                DB::table('teacher_classes')->insert([
                    'teacher_id' => $teacher->id,
                    'class_id' => $class->id,
                    'is_class_teacher' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $assignment;
        });
    }

    public function assignClassTeacher(
        Teacher $teacher,
        SchoolClass $class,
        AcademicSession $session,
        ?int $termId = null,
        bool $replaceExisting = false,
    ): TeacherAssignment {
        $this->assertEligibleForClass($teacher, $class);
        $this->assertPeriodBelongsToSession($session, $termId);

        return DB::transaction(function () use ($teacher, $class, $session, $termId, $replaceExisting): TeacherAssignment {
            // Serialize appointments for a class so two admins cannot appoint
            // different Class Teachers for the same academic period at once.
            SchoolClass::query()->whereKey($class->id)->lockForUpdate()->firstOrFail();

            $periodConflicts = TeacherAssignment::query()
                ->where('academic_session_id', $session->id)
                ->where('class_id', $class->id)
                ->where('assignment_type', 'class_teacher')
                ->where('is_active', true)
                ->where('teacher_id', '!=', $teacher->id)
                ->where(function ($period) use ($termId): void {
                    if ($termId === null) {
                        // A whole-session appointment overlaps every term allocation.
                        return;
                    }

                    $period->whereNull('term_id')->orWhere('term_id', $termId);
                });

            $existing = (clone $periodConflicts)->exists();
            $sessionWideConflict = $termId !== null && (clone $periodConflicts)->whereNull('term_id')->exists();

            if ($sessionWideConflict) {
                throw ValidationException::withMessages([
                    'teacher_id' => 'A different Class Teacher is appointed for the whole session. Replace that appointment at whole-session scope first.',
                ]);
            }

            if ($existing && ! $replaceExisting) {
                throw ValidationException::withMessages([
                    'teacher_id' => 'This class already has a Class Teacher for the selected academic period. Confirm replacement to change the appointment.',
                ]);
            }

            if ($replaceExisting) {
                $replacementQuery = TeacherAssignment::query()
                    ->where('academic_session_id', $session->id)
                    ->where('class_id', $class->id)
                    ->where('assignment_type', 'class_teacher')
                    ->where('is_active', true)
                    ->where('teacher_id', '!=', $teacher->id);

                if ($termId !== null) {
                    $replacementQuery->where('term_id', $termId);
                }

                $replacementQuery->update(['is_active' => false, 'updated_at' => now()]);
            }

            $assignment = TeacherAssignment::updateOrCreate([
                'academic_session_id' => $session->id,
                'term_id' => $termId,
                'teacher_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => null,
                'stream_id' => null,
                'assignment_type' => 'class_teacher',
            ], ['is_active' => true]);

            // The legacy pivot remains the live authorization projection for
            // attendance until all teacher-facing modules use session records.
            DB::table('teacher_classes')
                ->where('class_id', $class->id)
                ->where('is_class_teacher', true)
                ->update(['is_class_teacher' => false, 'updated_at' => now()]);

            $teacherClass = DB::table('teacher_classes')
                ->where('teacher_id', $teacher->id)
                ->where('class_id', $class->id)
                ->first();

            if ($teacherClass) {
                DB::table('teacher_classes')
                    ->where('teacher_id', $teacher->id)
                    ->where('class_id', $class->id)
                    ->update(['is_class_teacher' => true, 'updated_at' => now()]);
            } else {
                DB::table('teacher_classes')->insert([
                    'teacher_id' => $teacher->id,
                    'class_id' => $class->id,
                    'is_class_teacher' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $assignment;
        });
    }

    private function assertPeriodBelongsToSession(AcademicSession $session, ?int $termId): void
    {
        if ($termId !== null && ! $session->terms()->whereKey($termId)->exists()) {
            throw ValidationException::withMessages([
                'term_id' => 'The selected term does not belong to this academic session.',
            ]);
        }
    }

    private function assertStreamBelongsToClass(SchoolClass $class, ?int $streamId): void
    {
        if ($streamId !== null && ! Stream::whereKey($streamId)->where('class_id', $class->id)->exists()) {
            throw ValidationException::withMessages([
                'stream_id' => 'The selected stream does not belong to this class.',
            ]);
        }
    }
}
