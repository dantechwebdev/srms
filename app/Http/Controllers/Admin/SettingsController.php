<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SharedSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Module settings page. Every setting belongs to the administrator's
 * own module (selected at first login/registration, locked to the
 * account) and is fully editable by that module's administrators.
 * Nothing is inherited from another module.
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
