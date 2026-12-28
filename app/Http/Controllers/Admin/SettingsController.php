<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SharedSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Module settings page. Shared installation settings (identity,
 * contact, academic mirrors, report-card branding, terminology) are
 * editable only by administrators of the owning (first-initialized)
 * module and read-only for other modules; each module's own
 * notification toggles stay editable by its own administrators.
 * Enforcement is in SharedSettingsService, not just this page.
 */
class SettingsController extends Controller
{
    public function __construct(private readonly SharedSettingsService $shared) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Settings/Index', [
            'settings' => $this->shared->settingsForPage($request->user()),
            'sharedSettings' => $this->shared->payload($request->user()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'settings'   => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->shared->updateSettings($request->user(), $request->get('settings', []));

        return back()->with('success', 'Settings saved successfully.');
    }
}
