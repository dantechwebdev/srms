<?php

namespace App\Services;

use App\DTO\CreateClassDTO;
use App\DTO\CreateStreamDTO;
use App\DTO\UpdateClassDTO;
use App\DTO\UpdateStreamDTO;
use App\Exceptions\ClassException;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ClassService
{
    /**
     * All classes with stream and student counts.
     */
    public function list(array $filters = []): Collection
    {
        return SchoolClass::withCount(['students', 'streams'])
            ->with(['streams' => fn($q) => $q->withCount('students'), 'schoolLevel'])
            ->when(
                isset($filters['active_only']),
                fn($q) => $q->active()
            )
            ->orderBy('level')
            ->orderBy('name')
            ->get();
    }

    /**
     * Create a new class.
     *
     * @throws ClassException
     */
    public function createClass(CreateClassDTO $dto): SchoolClass
    {
        if (! SchoolLevel::active()->whereKey($dto->schoolLevelId)->exists()) {
            throw new InvalidArgumentException('Choose an active school level for this class.');
        }

        if (SchoolClass::where('name', $dto->name)->exists()) {
            throw ClassException::nameExists($dto->name);
        }

        return SchoolClass::create([
            'name'      => $dto->name,
            'level'     => $dto->level,
            'school_level_id' => $dto->schoolLevelId,
            'section' => $dto->section,
            'capacity'  => $dto->capacity,
            'is_active' => $dto->isActive,
        ]);
    }

    /**
     * Update an existing class.
     *
     * @throws ClassException
     */
    public function updateClass(SchoolClass $class, UpdateClassDTO $dto): SchoolClass
    {
        if (! SchoolLevel::active()->whereKey($dto->schoolLevelId)->exists()) {
            throw new InvalidArgumentException('Choose an active school level for this class.');
        }

        if (SchoolClass::where('name', $dto->name)
            ->where('id', '!=', $class->id)
            ->exists()
        ) {
            throw ClassException::nameExists($dto->name);
        }

        $class->update([
            'name'      => $dto->name,
            'level'     => $dto->level,
            'school_level_id' => $dto->schoolLevelId,
            'section' => $dto->section,
            'capacity'  => $dto->capacity,
            'is_active' => $dto->isActive,
        ]);

        return $class->fresh(['streams']);
    }

    /**
     * Delete a class. Blocked if students are enrolled.
     *
     * @throws ClassException
     */
    public function deleteClass(SchoolClass $class): void
    {
        if ($class->students()->exists()) {
            throw ClassException::cannotDeleteWithStudents();
        }

        DB::transaction(function () use ($class): void {
            $class->streams()->delete();
            $class->teachers()->detach();
            $class->subjects()->detach();
            $class->delete();
        });
    }

    /**
     * Toggle a class's active status.
     */
    public function toggleActive(SchoolClass $class): SchoolClass
    {
        $class->update(['is_active' => ! $class->is_active]);
        return $class->fresh();
    }

    /**
     * Create a stream within a class.
     *
     * @throws ClassException
     */
    public function createStream(CreateStreamDTO $dto): Stream
    {
        $class = SchoolClass::findOrFail($dto->classId);

        if (Stream::where('class_id', $dto->classId)
            ->where('name', $dto->name)
            ->exists()
        ) {
            throw ClassException::streamNameExists($dto->name, $class->name);
        }

        return Stream::create([
            'class_id'  => $dto->classId,
            'name'      => $dto->name,
            'capacity'  => $dto->capacity,
            'is_active' => $dto->isActive,
        ]);
    }

    /**
     * Update a stream.
     *
     * @throws ClassException
     */
    public function updateStream(Stream $stream, UpdateStreamDTO $dto): Stream
    {
        if (Stream::where('class_id', $stream->class_id)
            ->where('name', $dto->name)
            ->where('id', '!=', $stream->id)
            ->exists()
        ) {
            throw ClassException::streamNameExists($dto->name, $stream->class->name);
        }

        $stream->update([
            'name'      => $dto->name,
            'capacity'  => $dto->capacity,
            'is_active' => $dto->isActive,
        ]);

        return $stream->fresh();
    }

    /**
     * Delete a stream. Blocked if students are enrolled.
     *
     * @throws ClassException
     */
    public function deleteStream(Stream $stream): void
    {
        if ($stream->students()->exists()) {
            throw ClassException::cannotDeleteStreamWithStudents();
        }

        $stream->delete();
    }

    /**
     * All active classes formatted for dropdowns.
     */
    public function forSelect(?int $schoolLevelId = null, ?string $section = null): Collection
    {
        return SchoolClass::active()
            ->when($schoolLevelId, fn ($query) => $query->where('school_level_id', $schoolLevelId))
            ->when($schoolLevelId !== null, fn ($query) => $query->where('section', $section))
            ->with(['streams' => fn($q) => $q->active()])
            ->orderBy('level')
            ->orderBy('name')
            ->get(['id', 'name', 'level', 'school_level_id', 'section']);
    }
}
