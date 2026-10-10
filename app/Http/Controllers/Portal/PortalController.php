<?php

namespace App\Http\Controllers\Portal;

use App\Exceptions\ReportCardException;
use App\Http\Controllers\Controller;
use App\Models\ReportCard;
use App\Services\PinService;
use App\Services\ReportCard\ReportCardAuditService;
use App\Services\ReportCard\ReportCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PortalController extends Controller
{
    public function __construct(
        private readonly PinService             $pinService,
        private readonly ReportCardService      $reportCardService,
        private readonly ReportCardAuditService $audit,
    ) {}

    /**
     * PIN entry page — publicly accessible.
     */
    public function pinEntry(): InertiaResponse
    {
        return Inertia::render('Portal/PinEntry');
    }

    /**
     * Verify the PIN and redirect to the report card.
     */
    public function verifyPin(Request $request): RedirectResponse
    {
        $request->validate([
            'pin' => ['required', 'string', 'min:6', 'max:20'],
        ]);

        try {
            $result = $this->pinService->verify(
                strtoupper(trim($request->get('pin'))),
                $request->ip()
            );
        } catch (\App\Exceptions\PinException $e) {
            return back()->withErrors(['pin' => $e->getMessage()]);
        }

        if (! $result) {
            return back()->withErrors(['pin' => 'Invalid or revoked PIN. Please check and try again.']);
        }

        $card = ReportCard::where('exam_session_id', $result['exam_session']->id)
            ->where('student_id', $result['student']->id)
            ->where('state', 'published')
            ->first();

        if (! $card) {
            return back()->withErrors(['pin' => 'Report card is not yet available. Please check back later.']);
        }

        $this->audit->logPinView($card, $request->get('pin'), $request->ip());

        // Store in session for the view
        $request->session()->put('portal_card_id', $card->id);

        return redirect()->route('portal.report-card.view', $card);
    }

    /**
     * View a published report card (session-gated).
     */
    public function viewReportCard(Request $request, ReportCard $reportCard): InertiaResponse|RedirectResponse
    {
        // Ensure access was granted via PIN in this session
        if ($request->session()->get('portal_card_id') !== $reportCard->id) {
            return redirect()->route('portal.pin-entry');
        }

        if ($reportCard->state->value !== 'published') {
            return redirect()->route('portal.pin-entry');
        }

        $html = $this->reportCardService->render($reportCard);

        return Inertia::render('Portal/ReportCard', [
            'html'    => $html,
            'student' => $reportCard->student?->only(['full_name', 'admission_number']),
            'session' => $reportCard->examSession?->only(['name', 'term', 'year']),
        ]);
    }
}
