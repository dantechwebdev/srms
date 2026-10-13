<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\IssuePublicApiKeyRequest;
use App\Http\Requests\Settings\UpdateWebsiteContentRequest;
use App\Models\PublicApiKey;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School-side management of the public website content and public API
 * keys (mandate Sections 12-14). Separate from ProviderSettingsController
 * — that manages Nexora's own support/maintenance access; this manages a
 * public website frontend's read-only access to non-sensitive content.
 */
class WebsiteSettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function index(): Response
    {
        return Inertia::render('Admin/WebsiteSettings', [
            'content' => $this->settings->websiteContent(),
            'apiKeys' => PublicApiKey::orderByDesc('created_at')->get()->map(fn (PublicApiKey $k) => [
                'id'           => $k->id,
                'label'        => $k->label,
                'key_prefix'   => $k->key_prefix,
                'is_valid'     => $k->isValid(),
                'last_used_at' => $k->last_used_at?->toIso8601String(),
                'last_used_ip' => $k->last_used_ip,
            ]),
            'issuedKey' => session('plaintext_public_key'),
            'publicUrl' => url('/'),
        ]);
    }

    public function update(UpdateWebsiteContentRequest $request): RedirectResponse
    {
        $this->settings->update($request->validated());

        return back()->with('success', 'Website content updated.');
    }

    public function storeApiKey(IssuePublicApiKeyRequest $request): RedirectResponse
    {
        $result = PublicApiKey::issue($request->validated('label'), $request->user()->id);

        return back()->with('success', 'API key issued.')->with('plaintext_public_key', $result['token']);
    }

    public function revokeApiKey(PublicApiKey $key): RedirectResponse
    {
        $key->revoke();

        return back()->with('success', 'API key revoked.');
    }
}
