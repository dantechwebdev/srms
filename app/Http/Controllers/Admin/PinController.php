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
            'expiry_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'published_only' => ['boolean'],
        ]);

        $session = ExamSession::findOrFail($request->integer('exam_session_id'));
        $pins    = $this->pinService->generateForSession(
            $session, $request->user()->id,
            $request->integer('expiry_days') ?: null,
            $request->boolean('published_only'),
        );
        // Plaintext PINs exist only in this one response (hashed at rest).
        $plain = $pins->filter(fn ($p) => $p->plain_pin)
            ->map(fn ($p) => ['student_id' => $p->student_id, 'pin' => $p->plain_pin])
            ->values()->all();

        return redirect()->route('admin.pins.session', $session)
            ->with('success', "{$pins->count()} PIN(s) ready. Copy new PINs now — they cannot be shown again.")
            ->with('plain_pins', $plain);
    }

    public function showSession(\Illuminate\Http\Request $request, ExamSession $session): Response
    {
        return Inertia::render('Pins/Session', [
            'session' => $session->load('class'),
            'pins'    => $this->pinService->listForSession($session),
            'plainPins' => $request->session()->get('plain_pins', []),
        ]);
    }

    public function replace(Request $request, ReportPin $pin): RedirectResponse
    {
        $request->validate(['expiry_days' => ['nullable', 'integer', 'min:1', 'max:365']]);
        $new = $this->pinService->replace($pin, $request->user()->id, $request->integer('expiry_days') ?: null);

        return back()->with('success', 'PIN replaced. Copy the new PIN now — it cannot be shown again.')
            ->with('plain_pins', [['student_id' => $new->student_id, 'pin' => $new->plain_pin]]);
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
