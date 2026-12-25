<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SetupChecklistService;
use App\Services\SetupPromptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super-admin setup wizard.
 *
 * Routes (parent to wire inside the existing admin group):
 *   GET    /admin/setup                          -> index          (exists)
 *   POST   /admin/setup/steps/{step}/skip        -> skipStep
 *   DELETE /admin/setup/steps/{step}/skip        -> unskipStep
 *   POST   /admin/setup/dismiss-prompt           -> dismissPrompt
 */
class SetupController extends Controller
{
    public function __construct(
        private readonly SetupChecklistService $setup,
        private readonly SetupPromptService $prompt,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Setup', [
            'setup' => $this->setup->summary($request->user()),
        ]);
    }

    /** Skip an optional step (idempotent; required steps are rejected). */
    public function skipStep(Request $request, string $step): RedirectResponse
    {
        $this->setup->skipStep($step, $request->user());

        return back()->with('success', 'Step skipped. You can revisit it here any time.');
    }

    public function unskipStep(string $step): RedirectResponse
    {
        $this->setup->unskipStep($step);

        return back()->with('success', 'Step restored to your setup checklist.');
    }

    /**
     * "Go to Dashboard" on the first-login prompt: dismiss it for this
     * user (idempotent) and land on the dashboard. The wizard remains
     * accessible from the nav; nothing is blocked.
     */
    public function dismissPrompt(Request $request): RedirectResponse
    {
        $this->prompt->dismiss($request->user());

        return redirect('/admin/dashboard');
    }
}
