<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\IssuePublicApiKeyRequest;
use App\Http\Requests\Settings\UpdateWebsiteContentRequest;
use App\Models\PublicApiKey;
use App\Services\SettingsService;
use App\Services\SharedSettingsService;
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
    public function __construct(
        private readonly SettingsService $settings,
        private readonly SharedSettingsService $shared,
    ) {}

    public function index(\Illuminate\Http\Request $request): Response
    {
        return Inertia::render('Admin/WebsiteSettings', [
            'sharedSettings' => $this->shared->payload($request->user()),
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
        // Public website content is shared installation identity:
        // only the owning module's administrators may change it.
        $this->shared->authorizeManage($request->user());
        $this->settings->update($request->validated());
        $this->shared->audit('website_content.updated', $request->user(), [
            'keys' => array_keys($request->validated()),
        ]);

        return back()->with('success', 'Website content updated.');
    }

    public function storeApiKey(IssuePublicApiKeyRequest $request): RedirectResponse
    {
        $this->shared->authorizeManage($request->user());
        $result = PublicApiKey::issue($request->validated('label'), $request->user()->id);
        $this->shared->audit('website_api_key.issued', $request->user(), [
            'label' => $request->validated('label'),
        ]);

        return back()->with('success', 'API key issued.')->with('plaintext_public_key', $result['token']);
    }

    public function revokeApiKey(\Illuminate\Http\Request $request, PublicApiKey $key): RedirectResponse
    {
        $this->shared->authorizeManage($request->user());
        $label = $key->label;
        $key->revoke();
        $this->shared->audit('website_api_key.revoked', $request->user(), ['label' => $label]);

        return back()->with('success', 'API key revoked.');
    }
}
