<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use App\Models\ReportPin;
use App\Services\PinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PinController extends Controller
{
    public function __construct(private readonly PinService $pinService) {}

    public function index(): Response
    {
        return Inertia::render('Pins/Index', [
            'sessions' => ExamSession::with('class')->published()->orderByDesc('year')->get(),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $request->validate([
            'exam_session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
        ]);

        $session = ExamSession::findOrFail($request->integer('exam_session_id'));
        $pins    = $this->pinService->generateForSession($session, $request->user()->id);

        return redirect()->route('admin.pins.session', $session)
            ->with('success', "{$pins->count()} PIN(s) generated.");
    }

    public function showSession(ExamSession $session): Response
    {
        return Inertia::render('Pins/Session', [
            'session' => $session->load('class'),
            'pins'    => $this->pinService->listForSession($session),
        ]);
    }

    public function revoke(Request $request, ReportPin $pin): RedirectResponse
    {
        $this->pinService->revoke($pin, $request->user()->id);
        return back()->with('success', 'PIN revoked.');
    }

    public function revokeAll(Request $request, ExamSession $session): RedirectResponse
    {
        $count = $this->pinService->revokeAllForSession($session, $request->user()->id);
        return back()->with('success', "{$count} PIN(s) revoked.");
    }
}
