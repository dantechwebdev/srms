<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\DevelopmentalLearningArea;
use App\Models\DevelopmentalMilestone;
use App\Models\DevelopmentalMilestoneProgress;
use App\Models\DevelopmentalObservation;
use App\Models\NurseryTermSummary;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Term;
use App\Services\NurseryFrameworkService;
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Nursery class-teacher workspace: developmental observations (private
 * drafts, published pupil summaries), milestone progress marking, and
 * per-pupil term-summary compilation for Nursery-admin review.
 * Class-teacher scope only; other modules' teachers/admins cannot reach
 * these routes (teacher role + EnsureLevelModule) or records
 * (LevelScoped + explicit Nursery checks below).
 */
class NurseryObservationController extends Controller
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly NurseryFrameworkService $framework,
    ) {}

    public function index(Request $request): Response
    {
        $teacher = $this->access->teacherFor($request->user());
        abort_unless($teacher, 403);

        $nursery = $this->framework->nurseryLevel();
        abort_unless($nursery, 404);
        // Nursery-module teachers only: a Primary/Secondary teacher gets
        // no workspace, areas or Nursery calendar here.
        abort_unless((int) $teacher->school_level_id === (int) $nursery->id, 403);
        // Existing Nursery modules get standard areas even if they
        // initialized before the framework existed (idempotent).
        if ($nursery->isInitialized()) {
            $this->framework->ensureStandardAreas($nursery);
        }

        $classIds = $this->access->attendanceClassIds($request->user());
        $classes = SchoolClass::query()
            ->with('schoolLevel:id,code,name')
            ->whereIn('id', $classIds)
            ->whereHas('schoolLevel', fn ($query) => $query->where('code', SchoolLevel::NURSERY))
            ->orderBy('name')
            ->get(['id', 'name', 'school_level_id']);

        $requestedClassId = $request->integer('class_id') ?: null;
        if ($requestedClassId !== null) {
            abort_unless($classes->contains('id', $requestedClassId), 403);
        }

        $selectedClass = $requestedClassId
            ? $classes->firstWhere('id', $requestedClassId)
            : $classes->first();

        $students = $selectedClass
            ? Student::query()
                ->where('class_id', $selectedClass->id)
                ->where('school_level_id', $selectedClass->school_level_id)
                ->active()
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'admission_number'])
            : collect();

        $observations = $selectedClass
            ? DevelopmentalObservation::query()
                ->with('student:id,first_name,last_name') // learning_area label is synced from the tagged area
                ->where('class_id', $selectedClass->id)
                ->where('teacher_id', $teacher->id)
                ->orderByDesc('observed_on')
                ->orderByDesc('id')
                ->limit(100)
                ->get([
                    'id', 'student_id', 'class_id', 'teacher_id', 'observed_on',
                    'learning_area', 'learning_area_id', 'observation', 'strengths', 'next_steps',
                    'private_notes', 'public_summary', 'rating', 'status', 'published_at',
                ])
            : collect();

        $areas = DevelopmentalLearningArea::query()
            ->active()
            ->with(['milestones' => fn ($q) => $q->active()])
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'slug', 'sort_order']);

        $terms = Term::withoutGlobalScope('level_module')
            ->with('academicSession:id,name,is_current')
            ->where('school_level_id', $nursery->id)
            ->orderByDesc('academic_session_id')->orderBy('sequence')
            ->get(['id', 'academic_session_id', 'name', 'sequence', 'start_date', 'end_date', 'is_current']);

        $requestedTermId = $request->integer('term_id') ?: null;
        if ($requestedTermId !== null) {
            abort_unless($terms->contains('id', $requestedTermId), 403);
        }
        $selectedTerm = $requestedTermId
            ? $terms->firstWhere('id', $requestedTermId)
            : ($terms->firstWhere('is_current', true) ?? $terms->first());

        $progress = ($selectedClass && $selectedTerm)
            ? DevelopmentalMilestoneProgress::query()
                ->where('class_id', $selectedClass->id)
                ->where('term_id', $selectedTerm->id)
                ->get(['id', 'milestone_id', 'student_id', 'progress'])
            : collect();

        $summaries = $selectedClass
            ? NurseryTermSummary::query()
                ->with(['student:id,first_name,last_name', 'term:id,name,academic_session_id', 'term.academicSession:id,name'])
                ->where('class_id', $selectedClass->id)
                ->orderByDesc('updated_at')
                ->limit(100)
                ->get(['id', 'student_id', 'class_id', 'term_id', 'status', 'teacher_comment', 'snapshot', 'published_at', 'updated_at'])
            : collect();

        return Inertia::render('Teacher/Nursery/Observations', [
            'classes' => $classes,
            'students' => $students,
            'observations' => $observations,
            'selected_class_id' => $selectedClass?->id,
            'observed_on_default' => today()->toDateString(),
            'learning_areas' => $areas,
            'rating_options' => \App\Models\DevelopmentalRatingOption::query()
                ->where('school_level_id', $nursery->id)->where('is_active', true)
                ->orderBy('sort_order')->get(['code', 'label']),
            'terms' => $terms,
            'selected_term_id' => $selectedTerm?->id,
            'milestone_progress' => $progress,
            'term_summaries' => $summaries,
            'urls' => [
                'index' => route('teacher.nursery-observations.index'),
                'store' => route('teacher.nursery-observations.store'),
                'progress' => route('teacher.nursery-milestone-progress.store'),
                'compile' => route('teacher.nursery-term-summaries.store'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateObservation($request, creating: true);

        $teacher = $this->assertNurseryClassTeacher($request, (int) $data['class_id']);
        $student = $this->pupilInClass((int) $data['student_id'], (int) $data['class_id']);
        abort_unless($student, 422, 'Choose a pupil currently enrolled in this Nursery class.');

        DevelopmentalObservation::create([
            ...$this->observationAttributes($data),
            'class_id' => $data['class_id'],
            'student_id' => $data['student_id'],
            'teacher_id' => $teacher->id,
            'status' => 'draft',
        ]);

        return back()->with('success', 'Observation saved as a private draft. Publish a pupil summary when it is ready.');
    }

    public function update(Request $request, DevelopmentalObservation $observation): RedirectResponse
    {
        $teacher = $this->assertNurseryClassTeacher($request, (int) $observation->class_id);
        abort_unless($observation->teacher_id === $teacher->id, 403);

        $data = $this->validateObservation($request, creating: false, currentAreaId: $observation->learning_area_id);

        // Any edit returns the record to draft. The pupil sees nothing until
        // the teacher explicitly publishes the revised public summary.
        $observation->update([
            ...$this->observationAttributes($data),
            'status' => 'draft',
            'published_at' => null,
            'published_by' => null,
        ]);

        return back()->with('success', 'Observation updated and returned to private draft status.');
    }

    public function publish(Request $request, DevelopmentalObservation $observation): RedirectResponse
    {
        $teacher = $this->assertNurseryClassTeacher($request, (int) $observation->class_id);
        abort_unless($observation->teacher_id === $teacher->id, 403);

        $data = $request->validate([
            'public_summary' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        $observation->update([
            'public_summary' => $data['public_summary'],
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Pupil-facing progress summary published.');
    }

    /**
     * Mark milestone progress for one pupil in one term (bulk upsert).
     * Private staff data until a compiled term summary is published.
     */
    public function storeProgress(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'term_id' => ['required', 'integer'],
            'marks' => ['required', 'array', 'min:1', 'max:200'],
            'marks.*.milestone_id' => ['required', 'integer'],
            'marks.*.progress' => ['required', Rule::in(DevelopmentalMilestoneProgress::LEVELS)],
        ]);

        $teacher = $this->assertNurseryClassTeacher($request, (int) $data['class_id']);
        $pupil = $this->pupilInClass((int) $data['student_id'], (int) $data['class_id']);
        abort_unless($pupil, 422, 'Choose a pupil currently enrolled in this Nursery class.');
        $term = $this->nurseryTerm((int) $data['term_id']);

        $milestoneIds = collect($data['marks'])->pluck('milestone_id')->unique();
        $milestones = DevelopmentalMilestone::query()
            ->active()
            ->whereIn('id', $milestoneIds)
            ->whereHas('learningArea', fn ($q) => $q->active())
            ->get(['id', 'school_level_id']);
        abort_unless($milestones->count() === $milestoneIds->count(), 422,
            'One or more milestones are not active Nursery milestones.');

        foreach ($data['marks'] as $mark) {
            DevelopmentalMilestoneProgress::updateOrCreate(
                [
                    'milestone_id' => $mark['milestone_id'],
                    'student_id' => $pupil->id,
                    'term_id' => $term->id,
                ],
                [
                    'school_level_id' => $pupil->school_level_id,
                    'class_id' => $data['class_id'],
                    'teacher_id' => $teacher->id,
                    'progress' => $mark['progress'],
                ],
            );
        }

        return back()->with('success', 'Milestone progress saved privately for this pupil and term.');
    }

    /** Compile/recompile a pupil's draft term summary for admin review. */
    public function compileSummary(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'term_id' => ['required', 'integer'],
            'teacher_comment' => ['nullable', 'string', 'max:3000'],
        ]);

        $teacher = $this->assertNurseryClassTeacher($request, (int) $data['class_id']);
        $pupil = $this->pupilInClass((int) $data['student_id'], (int) $data['class_id']);
        abort_unless($pupil, 422, 'Choose a pupil currently enrolled in this Nursery class.');
        $term = $this->nurseryTerm((int) $data['term_id']);

        $this->framework->compile(
            $pupil, $term, (int) $data['class_id'], $teacher->id,
            array_key_exists('teacher_comment', $data) ? $data['teacher_comment'] : null,
        );

        return back()->with('success', 'Term summary compiled as a private draft for Nursery administrator review.');
    }

    private function validateObservation(Request $request, bool $creating, ?int $currentAreaId = null): array
    {
        $rules = [
            'observed_on' => ['required', 'date', 'before_or_equal:today'],
            // Framework tag (preferred) or legacy free text; one is required.
            'learning_area_id' => ['nullable', 'integer'],
            'learning_area' => ['nullable', 'string', 'max:100', 'required_without:learning_area_id'],
            'observation' => ['required', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:3000'],
            'next_steps' => ['nullable', 'string', 'max:3000'],
            'private_notes' => ['nullable', 'string', 'max:3000'],
            'public_summary' => ['nullable', 'string', 'max:3000'],
            'rating' => ['nullable', 'string', 'max:40'],
        ];
        if ($creating) {
            $rules = [
                'class_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('school_classes')],
                'student_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('students')],
                ...$rules,
            ];
        }

        $data = $request->validate($rules);
        if (! empty($data['rating'])) {
            $nurseryId = SchoolLevel::where('code', SchoolLevel::NURSERY)->value('id');
            $options = \App\Models\DevelopmentalRatingOption::withoutGlobalScope('level_module')
                ->where('school_level_id', $nurseryId)->where('is_active', true)->pluck('code');
            abort_unless($options->isEmpty() || $options->contains($data['rating']), 422,
                'Choose one of the configured developmental ratings.');
        }

        if (! empty($data['learning_area_id'])) {
            // LevelScoped query: another module's area is invisible here.
            // Deactivated areas cannot be newly tagged, but an observation
            // already tagged to one may keep its tag when revised.
            $area = DevelopmentalLearningArea::query()->find($data['learning_area_id']);
            abort_unless($area && ($area->is_active || $area->id === $currentAreaId), 422,
                'Choose an active Nursery learning area.');
            $data['_area'] = $area;
        }

        return $data;
    }

    private function observationAttributes(array $data): array
    {
        $area = $data['_area'] ?? null;

        return [
            'observed_on' => $data['observed_on'],
            'learning_area_id' => $area?->id,
            // Keep the denormalized label in sync for portal/legacy display.
            'learning_area' => $area?->name ?? $data['learning_area'],
            'observation' => $data['observation'],
            'strengths' => $data['strengths'] ?? null,
            'next_steps' => $data['next_steps'] ?? null,
            'private_notes' => $data['private_notes'] ?? null,
            'public_summary' => $data['public_summary'] ?? null,
            'rating' => $data['rating'] ?? null,
        ];
    }

    private function pupilInClass(int $studentId, int $classId): ?Student
    {
        return Student::query()
            ->whereKey($studentId)
            ->where('class_id', $classId)
            ->where('school_level_id', SchoolLevel::where('code', SchoolLevel::NURSERY)->value('id'))
            ->first();
    }

    private function nurseryTerm(int $termId): Term
    {
        $term = Term::withoutGlobalScope('level_module')
            ->whereKey($termId)
            ->where('school_level_id', SchoolLevel::where('code', SchoolLevel::NURSERY)->value('id'))
            ->first();
        abort_unless($term, 422, 'Choose a term from the Nursery module calendar.');

        return $term;
    }

    private function assertNurseryClassTeacher(Request $request, int $classId): Teacher
    {
        abort_unless($this->access->isClassTeacherOfClass($request->user(), $classId), 403);

        $classIsNursery = SchoolClass::query()
            ->whereKey($classId)
            ->whereHas('schoolLevel', fn ($query) => $query->where('code', SchoolLevel::NURSERY))
            ->exists();

        abort_unless($classIsNursery, 403);

        return $this->access->teacherFor($request->user()) ?? abort(403);
    }
}
