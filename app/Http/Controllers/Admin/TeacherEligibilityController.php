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
            'levels' => SchoolLevel::active()->orderBy('sort_order')->get(['id', 'code', 'name']),
            'subjects' => Subject::active()->with('schoolLevel:id,code,name')->orderBy('name')->get(['id', 'name', 'code', 'school_level_id', 'section']),
            'selectedLevels' => $teacher->levelEligibilities
                ->groupBy('school_level_id')
                ->map(fn ($rows) => [
                    'school_level_id' => (int) $rows->first()->school_level_id,
                    'sections' => $rows->first()->schoolLevel?->code === SchoolLevel::SECONDARY\n                        ? $rows->pluck('section')->filter()->values()->all()\n                        : [],
                ])->values(),
            'selectedSubjectIds' => $teacher->subjectEligibilities->pluck('subject_id')->map(fn ($id) => (int) $id)->values(),
        ]);
    }

    public function update(Request $request, Teacher $teacher, TeacherEligibilityService $service): RedirectResponse
    {
        $validated = $request->validate([
            'levels' => ['present', 'array'],
            'levels.*.school_level_id' => ['required', 'integer', 'distinct', 'exists:school_levels,id'],
            'levels.*.sections' => ['sometimes', 'array'],
            'levels.*.sections.*' => ['string', 'in:junior,senior'],
            'subject_ids' => ['present', 'array'],
            'subject_ids.*' => ['integer', 'distinct', 'exists:subjects,id'],
        ]);

        $service->syncEligibility($teacher, $validated['levels'], $validated['subject_ids']);

        return redirect()->route('admin.teachers.show', $teacher)
            ->with('success', 'Teaching eligibility updated successfully.');
    }
}
