<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DevelopmentalLearningArea;
use App\Models\DevelopmentalMilestone;
use App\Models\NurseryTermSummary;
use App\Models\SchoolLevel;
use App\Services\NurseryFrameworkService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Nursery administrator framework management: developmental learning
 * areas, milestones, and review/publication of compiled pupil term
 * summaries. Nursery module only — Primary/Secondary administrators get
 * 404 here and cross-module records are invisible via LevelScoped
 * route-model binding.
 */
class NurseryFrameworkController extends Controller
{
    public function __construct(private readonly NurseryFrameworkService $framework) {}

    public function index(Request $request): Response
    {
        $nursery = $this->assertNurseryAdmin($request);
        $this->framework->ensureStandardAreas($nursery);

        $areas = DevelopmentalLearningArea::query()
            ->with(['milestones' => fn ($q) => $q->withCount('progressRecords')])
            ->withCount('observations')
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        $summaries = NurseryTermSummary::query()
            ->with([
                'student:id,first_name,last_name,admission_number',
                'class:id,name',
                'term:id,name,academic_session_id',
                'term.academicSession:id,name',
                'teacher:id,first_name,last_name',
            ])
            ->orderByRaw("CASE status WHEN 'draft' THEN 0 WHEN 'reviewed' THEN 1 ELSE 2 END")
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get();

        return Inertia::render('Admin/Nursery/Framework', [
            'areas' => $areas,
            'term_summaries' => $summaries,
        ]);
    }

    // ── Learning areas ────────────────────────────────────────────────

    public function storeArea(Request $request): RedirectResponse
    {
        $nursery = $this->assertNurseryAdmin($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $slug = Str::slug($data['name']) ?: 'area';
        $base = $slug;
        $suffix = 2;
        while (DevelopmentalLearningArea::withoutGlobalScope('level_module')
            ->where('school_level_id', $nursery->id)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        DevelopmentalLearningArea::create([
            'school_level_id' => $nursery->id,
            'name' => trim($data['name']),
            'slug' => $slug,
            'sort_order' => (int) DevelopmentalLearningArea::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return back()->with('success', 'Learning area added.');
    }

    public function updateArea(Request $request, DevelopmentalLearningArea $area): RedirectResponse
    {
        $this->assertNurseryAdmin($request);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // Slug stays stable across renames so standard-area seeding stays
        // idempotent and never resurrects a renamed/deactivated area.
        $area->update(array_filter($data, fn ($v) => $v !== null));

        return back()->with('success', 'Learning area updated.');
    }

    // ── Milestones ────────────────────────────────────────────────────

    public function storeMilestone(Request $request): RedirectResponse
    {
        $nursery = $this->assertNurseryAdmin($request);
        $data = $request->validate([
            'learning_area_id' => ['required', 'integer'],
            'statement' => ['required', 'string', 'max:500'],
        ]);

        // LevelScoped lookup: another module's area cannot be targeted.
        $area = DevelopmentalLearningArea::query()->find($data['learning_area_id']);
        abort_unless($area, 422, 'Choose a Nursery learning area.');

        DevelopmentalMilestone::create([
            'school_level_id' => $nursery->id,
            'learning_area_id' => $area->id,
            'statement' => trim($data['statement']),
            'sort_order' => (int) DevelopmentalMilestone::query()
                ->where('learning_area_id', $area->id)->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return back()->with('success', 'Milestone added.');
    }

    public function updateMilestone(Request $request, DevelopmentalMilestone $milestone): RedirectResponse
    {
        $this->assertNurseryAdmin($request);
        $data = $request->validate([
            'statement' => ['sometimes', 'required', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $milestone->update(array_filter($data, fn ($v) => $v !== null));

        return back()->with('success', 'Milestone updated.');
    }

    public function destroyMilestone(Request $request, DevelopmentalMilestone $milestone): RedirectResponse
    {
        $this->assertNurseryAdmin($request);

        // Never destroy recorded pupil progress: a milestone with marks is
        // deactivated instead of deleted.
        if ($milestone->progressRecords()->exists()) {
            $milestone->update(['is_active' => false]);

            return back()->with('success', 'Milestone has recorded pupil progress, so it was deactivated instead of deleted.');
        }

        $milestone->delete();

        return back()->with('success', 'Milestone deleted.');
    }

    // ── Term summary review / publication ─────────────────────────────

    public function reviewSummary(Request $request, NurseryTermSummary $summary): RedirectResponse
    {
        $this->assertNurseryAdmin($request);
        abort_unless($summary->status === 'draft', 422, 'Only a draft term summary can be reviewed.');

        $summary->update([
            'status' => 'reviewed',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Term summary reviewed. It can now be published to the pupil portal.');
    }

    public function publishSummary(Request $request, NurseryTermSummary $summary): RedirectResponse
    {
        $this->assertNurseryAdmin($request);
        abort_unless($summary->status === 'reviewed', 422,
            'Review this term summary before publishing it to the pupil portal.');

        $summary->update([
            'status' => 'published',
            'published_by' => $request->user()->id,
            'published_at' => now(),
        ]);

        return back()->with('success', 'Term summary published to the pupil portal.');
    }

    /** Return to draft (also unpublishes): teacher may recompile after this. */
    public function returnSummary(Request $request, NurseryTermSummary $summary): RedirectResponse
    {
        $this->assertNurseryAdmin($request);
        abort_unless(in_array($summary->status, ['reviewed', 'published'], true), 422,
            'This term summary is already a draft.');

        $summary->update([
            'status' => 'draft',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'published_by' => null,
            'published_at' => null,
        ]);

        return back()->with('success', 'Term summary returned to draft and removed from the pupil portal.');
    }

    private function assertNurseryAdmin(Request $request): SchoolLevel
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::NURSERY, 404);

        return $level;
    }
}
