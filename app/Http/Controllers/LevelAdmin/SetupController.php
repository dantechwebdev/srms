<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Services\LevelSetupService;
use App\Services\SetupPromptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Level-admin setup wizard, strictly scoped to the authenticated
 * user's school level (see LevelSetupService for the boundary rules).
 * There is deliberately no level parameter anywhere here: a level
 * admin cannot view, skip or dismiss anything for another level, and
 * no endpoint here can modify central configuration.
 *
 * Routes (parent to wire inside the existing level-admin group):
 *   GET    /level-admin/setup                    -> index
 *   POST   /level-admin/setup/steps/{step}/skip  -> skipStep
 *   DELETE /level-admin/setup/steps/{step}/skip  -> unskipStep
 *   POST   /level-admin/setup/dismiss-prompt     -> dismissPrompt
 */
class SetupController extends Controller
{
    public function __construct(
        private readonly LevelSetupService $setup,
        private readonly SetupPromptService $prompt,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('LevelAdmin/Setup', [
            'setup' => $this->setup->summary($request->user()),
        ]);
    }

    /** Skip an optional step in this level only (idempotent). */
    public function skipStep(Request $request, string $step): RedirectResponse
    {
        $this->setup->skipStep($request->user(), $step);

        return back()->with('success', 'Step skipped. You can revisit it here any time.');
    }

    public function unskipStep(Request $request, string $step): RedirectResponse
    {
        $this->setup->unskipStep($request->user(), $step);

        return back()->with('success', 'Step restored to your setup checklist.');
    }

    /**
     * "Go to Dashboard" on the first-login prompt: dismiss it for this
     * user (idempotent) and land on the level dashboard.
     */
    public function dismissPrompt(Request $request): RedirectResponse
    {
        $this->prompt->dismiss($request->user());

        return redirect('/level-admin/dashboard');
    }
}
