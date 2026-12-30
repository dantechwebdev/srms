<?php

namespace App\Services;

use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Class-derived subject roster + curriculum (Secondary correction,
 * 2026-12-30). There is NO per-student subject selection any more:
 *
 *  - A student's subjects are inherited from their class placement
 *    (class name + arm + inclination, carried by the stream record).
 *  - The class curriculum is resolved from two sources, explicit
 *    first: class_subjects rows (stream-specific row wins over the
 *    class-wide row; is_offered=false excludes a subject for that
 *    placement) and catalogue subjects tagged with the placement's
 *    inclination — or tagged "General", which every inclination
 *    inherits — in the class's section (junior/senior).
 *  - Every active student in the placement is expected in every
 *    applicable curriculum subject. A subject outside the curriculum
 *    has an empty roster (result entry for it is refused) whenever a
 *    curriculum is configured at all; a placement with no curriculum
 *    configured yet keeps the legacy whole-class roster so an
 *    unconfigured school is flagged by indicators, not broken.
 *  - Non-Secondary classes are untouched: every active student in
 *    the class/stream is expected (Primary correction / Nursery).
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
     * The curriculum of one class placement: every subject that
     * applies to it, with requirement (compulsory|optional), report
     * order and max/pass overrides. Rows with is_offered=false are
     * explicit exclusions, included so callers can tell "configured
     * off" from "not configured"; filter on is_offered for the
     * applicable set.
     */
    public function curriculum(int $classId, ?int $streamId): array
    {
        $class = DB::table('school_classes')->where('id', $classId)
            ->first(['id', 'name', 'section', 'school_level_id']);
        if (! $class) {
            return [];
        }
        $bySubject = [];

        // Catalogue inheritance by inclination (Secondary only; other
        // modules have no inclination on their streams/subjects).
        $inclination = null;
        if ($streamId && Schema::hasColumn('subjects', 'inclination')) {
            $stream = Stream::withoutGlobalScope('level_module')
                ->with('class:id,name,section')->find($streamId);
            $inclination = $stream?->effectiveInclination();
        }
        if ($inclination !== null && $inclination !== '') {
            $inherited = DB::table('subjects')
                ->where('school_level_id', $class->school_level_id)
                ->where('section', $class->section ?: 'general')
                ->where('is_active', true)->whereNull('deleted_at')
                ->whereNotNull('inclination')
                ->where(fn ($q) => $q
                    ->whereRaw('LOWER(inclination) = ?', [strtolower($inclination)])
                    ->orWhereRaw('LOWER(inclination) = ?', ['general']))
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'section', 'inclination', 'is_compulsory', 'pass_mark', 'max_mark']);
            foreach ($inherited as $subject) {
                $bySubject[(int) $subject->id] = [
                    'subject_id' => (int) $subject->id,
                    'name' => $subject->name,
                    'code' => $subject->code,
                    'section' => $subject->section,
                    'inclination' => $subject->inclination,
                    'is_offered' => true,
                    'requirement' => $subject->is_compulsory ? 'compulsory' : 'optional',
                    'report_order' => 0,
                    'max_score' => null,
                    'pass_mark' => null,
                    'subject_max_mark' => $subject->max_mark ?? null,
                    'subject_pass_mark' => $subject->pass_mark ?? null,
                    'scheme_of_work' => null,
                    'stream_id' => $streamId,
                    'source' => 'inclination',
                    '_specificity' => 0,
                ];
            }
        }

        // Explicit class curriculum rows override inheritance; a
        // stream-specific row wins over the class-wide row, and a row
        // for another placement never applies here.
        if (Schema::hasTable('class_subjects')) {
            $rows = DB::table('class_subjects')
                ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
                ->where('class_subjects.class_id', $classId)
                ->where('subjects.is_active', true)->whereNull('subjects.deleted_at')
                ->get(['class_subjects.*', 'subjects.name', 'subjects.code',
                    'subjects.section', 'subjects.pass_mark as subject_pass_mark',
                    'subjects.max_mark as subject_max_mark',
                    Schema::hasColumn('subjects', 'inclination')
                        ? 'subjects.inclination' : DB::raw('NULL as inclination')]);
            foreach ($rows as $row) {
                $specificity = ($row->stream_id ?? null) === null ? 1
                    : ((int) $row->stream_id === (int) $streamId ? 2 : -1);
                if ($specificity < 0) {
                    continue;
                }
                if (isset($bySubject[(int) $row->subject_id])
                    && $specificity < $bySubject[(int) $row->subject_id]['_specificity']) {
                    continue;
                }
                $bySubject[(int) $row->subject_id] = [
                    'subject_id' => (int) $row->subject_id,
                    'name' => $row->name,
                    'code' => $row->code,
                    'section' => $row->section,
                    'inclination' => $row->inclination ?? null,
                    'is_offered' => (bool) ($row->is_offered ?? true),
                    'requirement' => ($row->requirement ?? 'optional') === 'elective'
                        ? 'optional' : ($row->requirement ?? 'optional'),
                    'report_order' => (int) ($row->report_order ?? 0),
                    'max_score' => $row->max_score ?? null,
                    'pass_mark' => $row->pass_mark ?? null,
                    'scheme_of_work' => $row->scheme_of_work ?? null,
                    'subject_max_mark' => $row->subject_max_mark ?? null,
                    'subject_pass_mark' => $row->subject_pass_mark ?? null,
                    'stream_id' => ($row->stream_id ?? null) !== null
                        ? (int) $row->stream_id : null,
                    'source' => 'class_curriculum',
                    '_specificity' => $specificity,
                ];
            }
        }

        return collect($bySubject)->values()
            ->map(fn ($r) => collect($r)->except('_specificity')->all())
            ->sortBy([['report_order', 'asc'], ['name', 'asc']])
            ->values()->all();
    }

    /** Applicable (offered) curriculum subject ids for a placement. */
    public function applicableSubjectIds(int $classId, ?int $streamId): array
    {
        return collect($this->curriculum($classId, $streamId))
            ->where('is_offered', true)->pluck('subject_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Is this subject part of the placement's curriculum? When no
     * curriculum is configured at all the legacy answer is true (the
     * hub indicator flags the unconfigured class instead).
     */
    public function subjectApplicable(int $classId, ?int $streamId, int $subjectId): bool
    {
        $curriculum = $this->curriculum($classId, $streamId);
        if ($curriculum === []) {
            return true;
        }
        foreach ($curriculum as $row) {
            if ($row['subject_id'] === $subjectId) {
                return $row['is_offered'];
            }
        }

        return false;
    }

    /**
     * Expected students for one subject in one class placement: every
     * active student of the placement when the subject is in its
     * curriculum, nobody when it is not. $academicSessionId is kept
     * for call-site compatibility; subjects no longer vary per
     * student or per session, only per class placement.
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
        if ($this->isSecondaryClass($classId)
            && ! $this->subjectApplicable($classId, $streamId, $subjectId)) {
            return collect();
        }

        return Student::query()
            ->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->active()
            ->orderBy('last_name')->orderBy('first_name')
            ->get($columns);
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
     * Governing curriculum config for a class/subject/placement
     * (requirement, max/pass, report order): the explicit
     * class_subjects row when configured, else the inclination-
     * inherited row. Null when the subject is not in the curriculum
     * (another placement's row never leaks its max/pass here).
     */
    public function classSubjectConfig(int $classId, int $subjectId, ?int $streamId): ?object
    {
        foreach ($this->curriculum($classId, $streamId) as $row) {
            if ($row['subject_id'] === $subjectId) {
                return (object) $row;
            }
        }

        return null;
    }
}
