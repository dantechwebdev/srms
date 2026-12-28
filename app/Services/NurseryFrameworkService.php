<?php

namespace App\Services;

use App\Models\DevelopmentalLearningArea;
use App\Models\DevelopmentalMilestoneProgress;
use App\Models\DevelopmentalObservation;
use App\Models\NurseryTermSummary;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Term;

/**
 * Nursery milestone framework: standard learning-area seeding and
 * per-pupil term compilation. Everything here is Nursery-module only;
 * callers enforce module/class-teacher scope before invoking.
 */
class NurseryFrameworkService
{
    /** Standard early-years learning areas, seeded idempotently. */
    public const STANDARD_AREAS = [
        ['communication-and-language', 'Communication & Language'],
        ['personal-social-emotional', 'Personal, Social & Emotional Development'],
        ['physical-development', 'Physical Development'],
        ['literacy', 'Literacy'],
        ['mathematics', 'Mathematics'],
        ['understanding-the-world', 'Understanding the World'],
        ['expressive-arts', 'Expressive Arts & Design'],
    ];

    /**
     * Seed the standard areas for the Nursery module. Idempotent and
     * rename-safe: existing areas (including admin-renamed or deactivated
     * ones, matched by slug) are never overwritten or duplicated.
     */
    public function ensureStandardAreas(SchoolLevel $level): void
    {
        if ($level->code !== SchoolLevel::NURSERY) {
            return;
        }

        foreach (self::STANDARD_AREAS as $i => [$slug, $name]) {
            DevelopmentalLearningArea::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'slug' => $slug],
                ['name' => $name, 'sort_order' => $i + 1, 'is_active' => true],
            );
        }
    }

    public function nurseryLevel(): ?SchoolLevel
    {
        return SchoolLevel::where('code', SchoolLevel::NURSERY)->first();
    }

    /**
     * Compile (or recompile) the draft term summary for one pupil:
     * published observations observed within the term, grouped by learning
     * area, plus the pupil's milestone progress for the term. Draft
     * observations and private notes never enter the snapshot. Recompiling
     * a reviewed summary returns it to draft for re-review; a published
     * summary is frozen and must be returned by an administrator first.
     */
    public function compile(Student $pupil, Term $term, int $classId, int $teacherId, ?string $teacherComment = null): NurseryTermSummary
    {
        $summary = NurseryTermSummary::withoutGlobalScope('level_module')
            ->where('student_id', $pupil->id)
            ->where('term_id', $term->id)
            ->first();

        if ($summary && $summary->status === 'published') {
            abort(422, 'This term summary is already published. A Nursery administrator must return it to draft before it can be recompiled.');
        }

        $snapshot = $this->buildSnapshot($pupil, $term);

        $attributes = [
            'school_level_id' => $pupil->school_level_id,
            'class_id' => $classId,
            'teacher_id' => $teacherId,
            'status' => 'draft',
            'snapshot' => $snapshot,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'published_by' => null,
            'published_at' => null,
        ];
        if ($teacherComment !== null) {
            $attributes['teacher_comment'] = $teacherComment;
        }

        if ($summary) {
            $summary->update($attributes);

            return $summary->refresh();
        }

        return NurseryTermSummary::create([
            ...$attributes,
            'student_id' => $pupil->id,
            'term_id' => $term->id,
            'teacher_comment' => $teacherComment,
        ]);
    }

    /** The compiled payload stored on the summary and shown in the portal once published. */
    public function buildSnapshot(Student $pupil, Term $term): array
    {
        $observations = DevelopmentalObservation::withoutGlobalScope('level_module')
            ->published()
            ->with('learningArea:id,name,sort_order')
            ->where('student_id', $pupil->id)
            ->whereBetween('observed_on', [$term->start_date->toDateString(), $term->end_date->toDateString()])
            ->orderBy('observed_on')->orderBy('id')
            ->get(['id', 'student_id', 'observed_on', 'learning_area', 'learning_area_id', 'public_summary']);

        $progress = DevelopmentalMilestoneProgress::withoutGlobalScope('level_module')
            ->with(['milestone:id,learning_area_id,statement,sort_order', 'milestone.learningArea:id,name,sort_order'])
            ->where('student_id', $pupil->id)
            ->where('term_id', $term->id)
            ->get();

        $areas = [];

        foreach ($observations as $observation) {
            $name = $observation->learningArea?->name ?? $observation->learning_area;
            $areas[$name] ??= ['name' => $name, 'sort_order' => $observation->learningArea?->sort_order ?? 999, 'observations' => [], 'milestones' => []];
            $areas[$name]['observations'][] = [
                'observed_on' => $observation->observed_on->toDateString(),
                'summary' => $observation->public_summary,
            ];
        }

        foreach ($progress as $record) {
            $area = $record->milestone?->learningArea;
            if (! $area) {
                continue;
            }
            $areas[$area->name] ??= ['name' => $area->name, 'sort_order' => $area->sort_order, 'observations' => [], 'milestones' => []];
            $areas[$area->name]['milestones'][] = [
                'statement' => $record->milestone->statement,
                'progress' => $record->progress,
                'sort_order' => $record->milestone->sort_order,
            ];
        }

        $areas = collect($areas)
            ->map(function (array $area) {
                $area['milestones'] = collect($area['milestones'])->sortBy('sort_order')
                    ->map(fn ($m) => ['statement' => $m['statement'], 'progress' => $m['progress']])
                    ->values()->all();

                return $area;
            })
            ->sortBy('sort_order')
            ->map(fn ($a) => ['name' => $a['name'], 'observations' => $a['observations'], 'milestones' => $a['milestones']])
            ->values()->all();

        return [
            'term_name' => $term->name,
            'session_name' => $term->academicSession?->name,
            'areas' => $areas,
            'observation_count' => $observations->count(),
            'milestone_count' => $progress->count(),
            'compiled_at' => now()->toIso8601String(),
        ];
    }
}
