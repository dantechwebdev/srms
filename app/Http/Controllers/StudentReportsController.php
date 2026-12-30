<?php

namespace App\Http\Controllers;

use App\Models\ReportCard;
use App\Services\ProfileImageService;
use App\Services\ReportCard\ReportCardRendererService;
use App\Services\ReportStudio\ReportGenerationService;
use App\Services\ReportStudio\StudentReportHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Learner report history (Phase 8): own published reports only —
 * current and historical — plus placements, promotion, attendance and
 * performance history, and photo updates. No other learner's data is
 * reachable by URL manipulation (ownership checked on every action).
 */
class StudentReportsController extends Controller
{
    public function __construct(
        private readonly StudentReportHistoryService $history,
        private readonly ReportCardRendererService $renderer,
        private readonly ReportGenerationService $generation,
    ) {}

    private function ownStudent(Request $request)
    {
        $student = $request->user()->student;
        abort_unless($student, 403, 'No learner profile is linked to this account.');

        return $student;
    }

    public function index(Request $request): InertiaResponse
    {
        $student = $this->ownStudent($request);
        $student->load(['schoolLevel', 'class', 'stream']);

        return Inertia::render('Student/Reports', [
            'student' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'class' => $student->class?->name,
                'stream' => $student->stream?->name,
                'photo_url' => $student->photo_url,
                'learner_term' => \App\Support\LevelModule::learnerTermForStudent($student),
            ],
            'history' => $this->history->history($student),
            'photo_approval_required' => $this->history->photoApprovalRequired(
                $student->school_level_id),
        ]);
    }

    public function show(Request $request, ReportCard $reportCard): Response
    {
        $student = $this->ownStudent($request);
        abort_unless((int) $reportCard->student_id === (int) $student->id, 403);
        abort_unless($reportCard->state->value === 'published', 404);

        return response($this->renderer->toHtml($reportCard))
            ->header('Content-Type', 'text/html');
    }

    public function pdf(Request $request, ReportCard $reportCard): Response
    {
        $student = $this->ownStudent($request);
        abort_unless((int) $reportCard->student_id === (int) $student->id, 403);
        abort_unless($reportCard->state->value === 'published', 404);

        return response($this->generation->pdfBytes($reportCard))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="report-card.pdf"');
    }

    public function submitPhoto(Request $request): RedirectResponse
    {
        $student = $this->ownStudent($request);
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp',
                'max:'.ProfileImageService::MAX_KB],
        ]);
        $result = $this->history->submitPhoto(
            $request->user(), $student, $request->file('photo'));

        return back()->with('success', $result->status === 'pending'
            ? 'Photo submitted for administrator approval.'
            : 'Photo updated.');
    }
}
