<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ReportCardException;
use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Services\ReportCard\ReportCardAuditService;
use App\Services\ReportCard\ReportCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReportCardController extends Controller
{
    public function __construct(
        private readonly ReportCardService      $service,
        private readonly ReportCardAuditService $audit,
    ) {}

    /**
     * List all report cards for a given exam session.
     */
    public function index(Request $request): InertiaResponse
    {
        $request->validate(['session_id' => ['required', 'exists:exam_sessions,id']]);

        $session = ExamSession::with('class')->findOrFail($request->integer('session_id'));
        $cards   = $this->service->forSession($session);
        $cards->each(fn (ReportCard $card) => $card->setAttribute('integrity_valid', $this->service->verify($card)));

        return Inertia::render('ReportCards/Index', [
            'session' => $session,
            'cards'   => $cards,
            'stats'   => [
                'total'     => $cards->count(),
                'generated' => $cards->where('state.value', 'generated')->count(),
                'locked'    => $cards->where('state.value', 'locked')->count(),
                'published' => $cards->where('state.value', 'published')->count(),
                'integrity_failed' => $cards->where('integrity_valid', false)->count(),
            ],
        ]);
    }

    /**
     * Bulk-generate report cards for all students in a session.
     */
    public function generateBulk(Request $request): RedirectResponse
    {
        $request->validate(['session_id' => ['required', 'exists:exam_sessions,id']]);

        $session   = ExamSession::findOrFail($request->integer('session_id'));
        $generated = $this->service->generateForSession($session, $request->user()->id);

        return redirect()->route('admin.report-cards.index', ['session_id' => $session->id])
            ->with('success', "{$generated->count()} report card(s) generated.");
    }

    /**
     * Generate / re-generate a single student's report card.
     */
    public function generate(Request $request, ReportCard $reportCard): RedirectResponse
    {
        try {
            $this->service->generate(
                $reportCard->student,
                $reportCard->examSession,
                $request->user()->id
            );
            return back()->with('success', 'Report card re-generated.');
        } catch (ReportCardException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Show a single report card with its audit trail.
     */
    public function show(ReportCard $reportCard): InertiaResponse
    {
        return Inertia::render('ReportCards/Show', [
            'card'  => $reportCard->load(['student.class', 'student.stream', 'examSession', 'generatedBy', 'lockedBy', 'publishedBy']),
            'trail' => $this->audit->trail($reportCard),
            'valid' => $this->service->verify($reportCard),
        ]);
    }

    /**
     * Preview the rendered HTML of a report card.
     */
    public function preview(ReportCard $reportCard): Response
    {
        try {
            $html = $this->service->render($reportCard);
            return response($html)->header('Content-Type', 'text/html');
        } catch (ReportCardException $e) {
            abort(409, $e->getMessage());
        }
    }

    /**
     * Lock a report card.
     */
    public function lock(Request $request, ReportCard $reportCard): RedirectResponse
    {
        try {
            $this->service->lock($reportCard, $request->user()->id);
            return back()->with('success', 'Report card locked.');
        } catch (ReportCardException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Unlock a report card.
     */
    public function unlock(Request $request, ReportCard $reportCard): RedirectResponse
    {
        try {
            $this->service->unlock($reportCard, $request->user()->id);
            return back()->with('success', 'Report card unlocked.');
        } catch (ReportCardException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Publish a locked report card.
     */
    public function publish(Request $request, ReportCard $reportCard): RedirectResponse
    {
        try {
            $this->service->publish($reportCard, $request->user()->id);
            return back()->with('success', 'Report card published. PDF generated.');
        } catch (ReportCardException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Revoke a published report card.
     */
    public function revoke(Request $request, ReportCard $reportCard): RedirectResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        try {
            $this->service->revoke($reportCard, $request->user()->id, $request->get('reason', ''));
            return back()->with('success', 'Report card revoked.');
        } catch (ReportCardException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Bulk lock all generated cards in a session.
     */
    public function bulkLock(Request $request): RedirectResponse
    {
        $request->validate(['session_id' => ['required', 'exists:exam_sessions,id']]);

        $cards = ReportCard::forSession($request->integer('session_id'))
            ->where('state', 'generated')
            ->get();
        $eligibleCount = $cards->count();

        $locked = 0;
        foreach ($cards as $card) {
            try {
                $this->service->lock($card, $request->user()->id);
                $locked++;
            } catch (ReportCardException) {
                continue;
            }
        }

        $skipped = $eligibleCount - $locked;
        $message = "{$locked} report card(s) locked.";
        if ($skipped > 0) {
            $message .= " {$skipped} card(s) were not locked and need integrity or workflow review.";
        }

        return back()->with('success', $message);
    }

    /**
     * Bulk publish all locked cards in a session.
     */
    public function bulkPublish(Request $request): RedirectResponse
    {
        $request->validate(['session_id' => ['required', 'exists:exam_sessions,id']]);

        $cards = ReportCard::forSession($request->integer('session_id'))
            ->where('state', 'locked')
            ->get();
        $eligibleCount = $cards->count();

        $published = 0;
        foreach ($cards as $card) {
            try {
                $this->service->publish($card, $request->user()->id);
                $published++;
            } catch (ReportCardException) {
                continue;
            }
        }

        $skipped = $eligibleCount - $published;
        $message = "{$published} report card(s) published.";
        if ($skipped > 0) {
            $message .= " {$skipped} card(s) remain locked and need review; check their integrity and workflow state.";
        }

        return back()->with('success', $message);
    }

    /**
     * Verified download via signed URL token.
     */
    public function download(Request $request, ReportCard $reportCard): Response
    {
        try {
            $html = $this->service->verifiedDownload($reportCard, $request->get('token', ''));
            return response($html)->header('Content-Type', 'text/html');
        } catch (ReportCardException $e) {
            abort(403, $e->getMessage());
        }
    }
}
