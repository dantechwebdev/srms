<?php

namespace App\Services;

use App\Enums\TeacherStatus;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Secondary timetable rules (phase 5).
 *
 * Every entry belongs to the Secondary module: the class, subject and
 * teacher must all be Secondary records, the subject's section
 * (junior/senior) must match the class's section, and the teacher must
 * hold level eligibility for that section (JSS/SSS). A teacher or a
 * class can never be double-booked: same-day overlapping slots are
 * rejected with an error naming the conflicting lesson; adjacent
 * periods (one ends exactly when the next starts) are fine.
 *
 * Lookups go through the LevelScoped global scope, so an id from the
 * Nursery/Primary module simply does not resolve for a Secondary
 * administrator — cross-module records stay invisible, not leaked.
 */
class TimetableService
{
    private const SECTION_LABELS = [
        'junior' => 'Junior Secondary (JSS)',
        'senior' => 'Senior Secondary (SSS)',
    ];

    /**
     * @param  array{class_id:int, subject_id:int, teacher_id:int, day_of_week:int,
     *               period_label:?string, start_time:string, end_time:string}  $data
     */
    public function create(SchoolLevel $secondary, array $data): TimetableEntry
    {
        return $this->save($secondary, $data, null);
    }

    public function update(SchoolLevel $secondary, TimetableEntry $entry, array $data): TimetableEntry
    {
        return $this->save($secondary, $data, $entry);
    }

    private function save(SchoolLevel $secondary, array $data, ?TimetableEntry $existing): TimetableEntry
    {
        $class = SchoolClass::query()->find($data['class_id']);
        if (! $class || (int) $class->school_level_id !== (int) $secondary->id) {
            throw ValidationException::withMessages([
                'class_id' => 'Choose a Secondary (JSS/SSS) class. Timetable entries exist only in the Secondary module.',
            ]);
        }
        if (! isset(self::SECTION_LABELS[$class->section])) {
            throw ValidationException::withMessages([
                'class_id' => "{$class->name} has no Junior/Senior section set, so it cannot be timetabled yet. Set the class section first.",
            ]);
        }

        $subject = Subject::query()->find($data['subject_id']);
        if (! $subject || (int) $subject->school_level_id !== (int) $secondary->id) {
            throw ValidationException::withMessages([
                'subject_id' => 'Choose a Secondary subject. Subjects from another module cannot be timetabled here.',
            ]);
        }
        if (($subject->section ?: 'general') !== $class->section) {
            throw ValidationException::withMessages([
                'subject_id' => "{$subject->name} is a ".(self::SECTION_LABELS[$subject->section] ?? 'General')
                    ." subject and cannot be timetabled for {$class->name} ("
                    .self::SECTION_LABELS[$class->section].').',
            ]);
        }

        $teacher = Teacher::query()->find($data['teacher_id']);
        if (! $teacher || (int) $teacher->school_level_id !== (int) $secondary->id) {
            throw ValidationException::withMessages([
                'teacher_id' => 'Choose a Secondary teacher. Teachers from another module cannot be timetabled here.',
            ]);
        }
        if ($teacher->status !== TeacherStatus::Active || $teacher->trashed()) {
            throw ValidationException::withMessages([
                'teacher_id' => "{$teacher->full_name} is not an active teacher and cannot be timetabled.",
            ]);
        }

        $eligible = DB::table('teacher_level_eligibilities')
            ->where('teacher_id', $teacher->id)
            ->where('school_level_id', $secondary->id)
            ->where('section', $class->section)
            ->exists();
        if (! $eligible) {
            throw ValidationException::withMessages([
                'teacher_id' => "{$teacher->full_name} is not eligible to teach "
                    .self::SECTION_LABELS[$class->section]
                    ." classes, so they cannot be timetabled for {$class->name}. "
                    .'Update the teacher\'s eligibility first if that is wrong.',
            ]);
        }

        $start = TimetableEntry::formatTime($data['start_time']);
        $end = TimetableEntry::formatTime($data['end_time']);
        if ($start === null || $end === null || $end <= $start) {
            throw ValidationException::withMessages([
                'end_time' => 'The lesson must end after it starts.',
            ]);
        }

        return DB::transaction(function () use ($secondary, $data, $existing, $class, $teacher, $start, $end) {
            // Serialize concurrent saves for the same class/teacher so two
            // administrators cannot both pass the conflict check at once.
            SchoolClass::query()->whereKey($class->id)->lockForUpdate()->first();
            Teacher::query()->whereKey($teacher->id)->lockForUpdate()->first();

            $this->assertNoConflicts($data, $existing, $class, $teacher, $start, $end);

            $attributes = [
                'school_level_id' => $secondary->id,
                'class_id' => $class->id,
                'subject_id' => (int) $data['subject_id'],
                'teacher_id' => $teacher->id,
                'day_of_week' => (int) $data['day_of_week'],
                'period_label' => ($data['period_label'] ?? null) ?: null,
                'start_time' => $start,
                'end_time' => $end,
            ];

            if ($existing) {
                $existing->update($attributes);

                return $existing->refresh();
            }

            return TimetableEntry::create($attributes);
        });
    }

    private function assertNoConflicts(
        array $data,
        ?TimetableEntry $existing,
        SchoolClass $class,
        Teacher $teacher,
        string $start,
        string $end,
    ): void {
        // Strict overlap: a lesson ending at 08:40 and another starting
        // at 08:40 are adjacent periods, not a clash.
        $overlaps = TimetableEntry::query()
            ->with(['schoolClass:id,name', 'subject:id,name', 'teacher:id,first_name,last_name,middle_name'])
            ->where('day_of_week', (int) $data['day_of_week'])
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
            ->where(fn ($q) => $q->where('teacher_id', $teacher->id)->orWhere('class_id', $class->id))
            ->orderBy('start_time')
            ->get();

        $day = TimetableEntry::DAYS[(int) $data['day_of_week']] ?? 'that day';
        $errors = [];

        $teacherClash = $overlaps->firstWhere('teacher_id', $teacher->id);
        if ($teacherClash) {
            $errors['teacher_id'] = "Teacher clash on {$day}: {$teacher->full_name} already teaches "
                ."{$teacherClash->subject?->name} to {$teacherClash->schoolClass?->name}, "
                .TimetableEntry::formatTime($teacherClash->start_time).'–'
                .TimetableEntry::formatTime($teacherClash->end_time)
                .', which overlaps this lesson.';
        }

        $classClash = $overlaps->firstWhere('class_id', $class->id);
        if ($classClash) {
            $errors['class_id'] = "Class clash on {$day}: {$class->name} already has "
                ."{$classClash->subject?->name} with {$classClash->teacher?->full_name}, "
                .TimetableEntry::formatTime($classClash->start_time).'–'
                .TimetableEntry::formatTime($classClash->end_time)
                .', which overlaps this lesson.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Weekly entries for one class, ordered for the grid/day list. */
    public function forClass(int $classId): Collection
    {
        return $this->present(TimetableEntry::query()->where('class_id', $classId));
    }

    /** Weekly entries for one teacher, ordered for the grid/day list. */
    public function forTeacher(int $teacherId): Collection
    {
        return $this->present(TimetableEntry::query()->where('teacher_id', $teacherId));
    }

    /** Shape shared by the admin grid, teacher view and student portal. */
    private function present($query): Collection
    {
        return $query
            ->with([
                'schoolClass:id,name,section',
                'subject:id,name,code,section',
                'teacher:id,first_name,last_name,middle_name',
            ])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get()
            ->map(fn (TimetableEntry $entry) => [
                'id' => $entry->id,
                'class_id' => $entry->class_id,
                'subject_id' => $entry->subject_id,
                'teacher_id' => $entry->teacher_id,
                'day_of_week' => $entry->day_of_week,
                'day_name' => $entry->day_name,
                'period_label' => $entry->period_label,
                'start_time' => TimetableEntry::formatTime($entry->start_time),
                'end_time' => TimetableEntry::formatTime($entry->end_time),
                'class' => $entry->schoolClass
                    ? ['id' => $entry->schoolClass->id, 'name' => $entry->schoolClass->name, 'section' => $entry->schoolClass->section]
                    : null,
                'subject' => $entry->subject
                    ? ['id' => $entry->subject->id, 'name' => $entry->subject->name, 'code' => $entry->subject->code, 'section' => $entry->subject->section]
                    : null,
                'teacher' => $entry->teacher
                    ? ['id' => $entry->teacher->id, 'full_name' => $entry->teacher->full_name]
                    : null,
            ])
            ->values();
    }
}
