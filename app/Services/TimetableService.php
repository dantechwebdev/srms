<?php

namespace App\Services;

use App\DTO\TimetableEntryDTO;
use App\Exceptions\TimetableException;
use App\Models\Period;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Timetable entry management.
 *
 * The teacher-conflict rule is also a real database unique constraint
 * (timetable_entries carries no nullable column in that index), so this
 * service's own check mainly produces a clear, named exception instead of
 * a raw SQL constraint-violation message — the database is the backstop,
 * this is the user-facing layer.
 *
 * The class/stream and room conflicts are NOT backed by a database unique
 * constraint (see the migration's own comment for why: both columns are
 * nullable, and a unique index would wrongly treat two NULLs as
 * non-conflicting) — this service is the only place those two rules are
 * enforced, and it handles the nullable cases correctly:
 *   - a whole-class entry (stream_id null) conflicts with EVERY entry for
 *     that class/period, stream-specific or not, since the whole class is
 *     occupied either way;
 *   - a stream-specific entry conflicts only with the same stream or a
 *     whole-class entry, never with a different stream;
 *   - a room conflict is only checked when a room is actually set.
 */
class TimetableService
{
    /**
     * @throws TimetableException
     */
    public function createEntry(TimetableEntryDTO $dto): TimetableEntry
    {
        return DB::transaction(function () use ($dto): TimetableEntry {
            $this->checkConflicts($dto);

            return TimetableEntry::create([
                'class_id'   => $dto->classId,
                'stream_id'  => $dto->streamId,
                'subject_id' => $dto->subjectId,
                'teacher_id' => $dto->teacherId,
                'period_id'  => $dto->periodId,
                'term_id'    => $dto->termId,
                'weekday'    => $dto->weekday,
                'room'       => $dto->room,
            ]);
        });
    }

    /**
     * @throws TimetableException
     */
    public function updateEntry(TimetableEntry $entry, TimetableEntryDTO $dto): TimetableEntry
    {
        return DB::transaction(function () use ($entry, $dto): TimetableEntry {
            $this->checkConflicts($dto, excludingEntryId: $entry->id);

            $entry->update([
                'class_id'   => $dto->classId,
                'stream_id'  => $dto->streamId,
                'subject_id' => $dto->subjectId,
                'teacher_id' => $dto->teacherId,
                'period_id'  => $dto->periodId,
                'term_id'    => $dto->termId,
                'weekday'    => $dto->weekday,
                'room'       => $dto->room,
            ]);

            return $entry->fresh();
        });
    }

    public function deleteEntry(TimetableEntry $entry): void
    {
        $entry->delete();
    }

    /**
     * @throws TimetableException
     */
    private function checkConflicts(TimetableEntryDTO $dto, ?int $excludingEntryId = null): void
    {
        $base = TimetableEntry::query()
            ->where('term_id', $dto->termId)
            ->where('weekday', $dto->weekday)
            ->where('period_id', $dto->periodId)
            ->when($excludingEntryId, fn ($q) => $q->where('id', '!=', $excludingEntryId));

        // Teacher: cannot be in two places at once, full stop.
        $teacherClash = (clone $base)->where('teacher_id', $dto->teacherId)->first();
        if ($teacherClash) {
            $teacher = Teacher::find($dto->teacherId);
            $period  = Period::find($dto->periodId);
            throw TimetableException::teacherConflict($teacher?->full_name ?? 'This teacher', $period?->name ?? 'this period', $dto->weekday);
        }

        // Class/stream: a whole-class entry (stream_id null) occupies every
        // stream; a stream-specific entry only occupies its own stream (and
        // conflicts with an existing whole-class entry, since that also
        // covers this stream).
        $classClash = (clone $base)->where('class_id', $dto->classId)
            ->where(function ($q) use ($dto) {
                $q->whereNull('stream_id'); // an existing whole-class entry always clashes
                if ($dto->streamId !== null) {
                    $q->orWhere('stream_id', $dto->streamId);
                } elseif ($dto->streamId === null) {
                    // This new entry is whole-class, so ANY existing entry
                    // for this class/period clashes, stream-specific or not.
                    $q->orWhereNotNull('stream_id');
                }
            })
            ->first();
        if ($classClash) {
            $class  = SchoolClass::find($dto->classId);
            $period = Period::find($dto->periodId);
            throw TimetableException::classConflict($class?->name ?? 'This class', $period?->name ?? 'this period', $dto->weekday);
        }

        // Room: only checked when a room is actually set.
        if ($dto->room !== null && trim($dto->room) !== '') {
            $roomClash = (clone $base)->where('room', $dto->room)->first();
            if ($roomClash) {
                $period = Period::find($dto->periodId);
                throw TimetableException::roomConflict($dto->room, $period?->name ?? 'this period', $dto->weekday);
            }
        }
    }

    /**
     * The full weekly timetable for a class/stream in a term, grouped by
     * weekday then ordered by period — the shape a printable view needs.
     *
     * @return Collection<int, Collection<int, TimetableEntry>>
     */
    public function weeklyForClass(int $classId, int $termId, ?int $streamId = null): Collection
    {
        return TimetableEntry::with(['subject', 'teacher', 'period'])
            ->where('class_id', $classId)
            ->where('term_id', $termId)
            ->where(function ($q) use ($streamId) {
                $q->whereNull('stream_id');
                if ($streamId !== null) {
                    $q->orWhere('stream_id', $streamId);
                }
            })
            ->get()
            ->sortBy(fn (TimetableEntry $e) => $e->period->sequence)
            ->groupBy('weekday');
    }

    /**
     * The full weekly timetable for one teacher across every class they
     * teach — what a teacher's own "my timetable" view needs.
     */
    public function weeklyForTeacher(int $teacherId, int $termId): Collection
    {
        return TimetableEntry::with(['subject', 'class', 'stream', 'period'])
            ->where('teacher_id', $teacherId)
            ->where('term_id', $termId)
            ->get()
            ->sortBy(fn (TimetableEntry $e) => $e->period->sequence)
            ->groupBy('weekday');
    }
}
