<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\TeacherEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeacherEligibilityController extends Controller
{
    public function edit(Teacher $teacher): Response
    {
        $teacher->load(['levelEligibilities.schoolLevel', 'subjectEligibilities.subject']);

        return Inertia::render('Teachers/Eligibility', [
            'teacher' => $teacher,
            'levels' => \App\Support\LevelModule::ownLevelOptions(),
            'subjects' => Subject::active()->orderBy('name')->get(['id', 'name', 'code', 'school_level_id', 'section']),
            'selectedLevels' => $teacher->levelEligibilities
                ->groupBy('school_level_id')
                ->map(fn ($rows) => [
                    'school_level_id' => (int) $rows->first()->school_level_id,
                    'sections' => $rows->first()->schoolLevel?->code === SchoolLevel::SECONDARY
                        ? $rows->pluck('section')->filter()->values()->all()
                        : [],
                ])->values(),
            'selectedSubjectIds' => $teacher->subjectEligibilities->pluck('subject_id')->map(fn ($id) => (int) $id)->values(),
        ]);
    }

    public function update(Request $request, Teacher $teacher, TeacherEligibilityService $service): RedirectResponse
    {
        $validated = $request->validate([
            'levels' => ['present', 'array'],
            'levels.*.school_level_id' => ['required', 'integer', 'distinct', \Illuminate\Validation\Rule::in([\App\Support\LevelModule::currentLevelId()])],
            'levels.*.sections' => ['sometimes', 'array'],
            'levels.*.sections.*' => ['string', 'in:junior,senior'],
            'subject_ids' => ['present', 'array'],
            'subject_ids.*' => ['integer', 'distinct', \App\Support\LevelModule::existsInModule('subjects')],
        ]);

        $service->syncEligibility($teacher, $validated['levels'], $validated['subject_ids']);

        return redirect()->route('admin.teachers.show', $teacher)
            ->with('success', 'Teaching eligibility updated successfully.');
    }
}
