<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ReportCardException;
use App\Http\Controllers\Controller;
use App\Mail\ReportCardReleasedMail;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Services\NotificationMailer;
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
        private readonly NotificationMailer     $mailer,
    ) {}

    /**
     * List all report cards for a given exam session.
     */
    public function index(Request $request): InertiaResponse
    {
        $request->validate(['session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')]]);

        $session = ExamSession::with('class')->findOrFail($request->integer('session_id'));
        $cards   = $this->service->forSession($session);

        return Inertia::render('ReportCards/Index', [
            'session' => $session,
            'cards'   => $cards,
            'stats'   => [
                'total'     => $cards->count(),
                'generated' => $cards->where('state.value', 'generated')->count(),
                'locked'    => $cards->where('state.value', 'locked')->count(),
                'published' => $cards->where('state.value', 'published')->count(),
            ],
        ]);
    }

    /**
     * Bulk-generate report cards for all students in a session.
     */
    public function generateBulk(Request $request): RedirectResponse
    {
        $request->validate(['session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')]]);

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
        $html = $this->service->render($reportCard);
        return response($html)->header('Content-Type', 'text/html');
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
            $counts = $this->notifyReleased([$reportCard]);

            return back()->with('success',
                'Report card published. PDF generated. '.$this->emailSummary($counts));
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
        $request->validate(['session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')]]);

        $cards = ReportCard::forSession($request->integer('session_id'))
            ->where('state', 'generated')
            ->get();

        $locked = 0;
        foreach ($cards as $card) {
            try {
                $this->service->lock($card, $request->user()->id);
                $locked++;
            } catch (ReportCardException) {
                continue;
            }
        }

        return back()->with('success', "{$locked} report card(s) locked.");
    }

    /**
     * Bulk publish all locked cards in a session.
     */
    public function bulkPublish(Request $request): RedirectResponse
    {
        $request->validate(['session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')]]);

        $cards = ReportCard::forSession($request->integer('session_id'))
            ->where('state', 'locked')
            ->get();

        $publishedCards = [];
        foreach ($cards as $card) {
            try {
                $this->service->publish($card, $request->user()->id);
                $publishedCards[] = $card;
            } catch (ReportCardException) {
                continue;
            }
        }

        $counts = $this->notifyReleased($publishedCards);

        return back()->with('success',
            count($publishedCards).' report card(s) published. '.$this->emailSummary($counts));
    }

    /**
     * Email a release notice per published card (no PIN, no grades).
     * Failure-isolated and deduped per student+email so a bulk publish
     * never sends the same family duplicates. Returns sent/skipped/failed
     * counts; deduped cards are not counted again.
     *
     * @param  iterable<ReportCard>  $cards
     * @return array{sent: int, skipped: int, failed: int}
     */
    private function notifyReleased(iterable $cards): array
    {
        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        $seen   = [];

        foreach ($cards as $card) {
            try {
                $card->loadMissing(['student.guardians', 'student.user', 'student.class', 'examSession']);
                $student = $card->student;
                $email   = $student ? NotificationMailer::studentContactEmail($student) : null;

                $key = ($student?->id ?? $card->id).'|'.strtolower((string) $email);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $result = $this->mailer->send(
                    $email,
                    new ReportCardReleasedMail($card, $this->mailer->branding()),
                    'report_cards',
                );
            } catch (\Throwable) {
                $result = 'failed';
            }

            $counts[$result]++;
        }

        return $counts;
    }

    /** @param array{sent: int, skipped: int, failed: int} $counts */
    private function emailSummary(array $counts): string
    {
        return "Release emails: {$counts['sent']} sent, {$counts['skipped']} skipped, {$counts['failed']} failed.";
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
