<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LevelSetupService;
use App\Services\SetupPromptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Legacy setup URLs. Setup belongs to the administrator's own module
 * (LevelSetupService); these endpoints delegate/redirect there and can
 * never touch another level's setup progress.
 */
class SetupController extends Controller
{
    public function __construct(
        private readonly LevelSetupService $setup,
        private readonly SetupPromptService $prompt,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('level-admin.setup');
    }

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

    public function dismissPrompt(Request $request): RedirectResponse
    {
        $this->prompt->dismiss($request->user());

        return redirect('/level-admin/dashboard');
    }
}
