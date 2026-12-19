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
                        && ($row['section'] === ($subject->section ?? ''));
                });

                if (! $eligible) {
                    throw ValidationException::withMessages([
                        'subject_ids' => "{$subject->name} is outside the teacher's level and section eligibility.",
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
        $section = $class->section ?? '';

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
            if ((int) $subject->school_level_id !== $levelId || ($subject->section ?? '') !== $section) {
                throw ValidationException::withMessages([
                    'subject_id' => 'The subject does not belong to this class level and section.',
                ]);
            }

            if (! $class->subjects()->where('subjects.id', $subject->id)->exists()) {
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
        $this->assertEligibleForClass($teacher, $class, $subject);
        $this->assertPeriodBelongsToSession($session, $termId);
        $this->assertStreamBelongsToClass($class, $streamId);

        return TeacherAssignment::firstOrCreate([
            'academic_session_id' => $session->id,
            'term_id' => $termId,
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'stream_id' => $streamId,
            'assignment_type' => 'subject',
        ], ['is_active' => true]);
    }

    public function assignClassTeacher(
        Teacher $teacher,
        SchoolClass $class,
        AcademicSession $session,
        ?int $termId = null,
    ): TeacherAssignment {
        $this->assertEligibleForClass($teacher, $class);
        $this->assertPeriodBelongsToSession($session, $termId);

        $existing = TeacherAssignment::query()
            ->where('academic_session_id', $session->id)
            ->where('class_id', $class->id)
            ->where('assignment_type', 'class_teacher')
            ->where('is_active', true)
            ->where('term_id', $termId)
            ->where('teacher_id', '!=', $teacher->id)
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'teacher_id' => 'This class already has a Class Teacher for the selected academic period.',
            ]);
        }

        return TeacherAssignment::updateOrCreate([
            'academic_session_id' => $session->id,
            'term_id' => $termId,
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => null,
            'stream_id' => null,
            'assignment_type' => 'class_teacher',
        ], ['is_active' => true]);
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
