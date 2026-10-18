<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\IssueProviderCredentialRequest;
use App\Models\ProviderCredential;
use App\Services\Provider\InstallationService;
use App\Services\Provider\ProviderAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets the school's own administrator control what a Nexora provider can
 * access — issuing scoped credentials, revoking them, and reviewing the
 * provider audit trail. This is the school-side half of the provider
 * integration boundary; AuthenticateProvider and ProviderController are
 * the provider-side half. The two are never mixed: an admin here can
 * manage credentials, but cannot use a provider credential to act as a
 * school user, and a provider credential can never be used to log in as
 * a school admin — the two authorization systems are completely separate,
 * as the mandate requires.
 */
class ProviderSettingsController extends Controller
{
    public function __construct(
        private readonly InstallationService  $installations,
        private readonly ProviderAuditService $audit,
    ) {}

    public function index(): Response
    {
        $installation = $this->installations->current();

        $credentials = ProviderCredential::query()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ProviderCredential $c) => [
                'id'            => $c->id,
                'label'         => $c->label,
                'token_prefix'  => $c->token_prefix,
                'scopes'        => $c->scopes,
                'expires_at'    => $c->expires_at?->toIso8601String(),
                'revoked_at'    => $c->revoked_at?->toIso8601String(),
                'last_used_at'  => $c->last_used_at?->toIso8601String(),
                'last_used_ip'  => $c->last_used_ip,
                'is_valid'      => $c->isValid(),
                'revoke_url'    => route('admin.provider.credentials.revoke', $c),
            ]);

        return Inertia::render('Provider/Index', [
            'installation' => [
                'installation_id' => $installation->installation_id,
                'app_version'     => $installation->app_version,
                'enabled'         => $installation->provider_integration_enabled,
                'last_contact'    => $installation->last_provider_contact_at?->toIso8601String(),
            ],
            'credentials'  => $credentials,
            'auditLog'     => $this->audit->recent(50)->map(fn ($log) => [
                'action'    => $log->action,
                'outcome'   => $log->outcome,
                'reason'    => $log->reason,
                'ip'        => $log->ip_address,
                'at'        => $log->created_at->toIso8601String(),
                'credential'=> $log->credential?->label,
            ]),
            'availableScopes' => $this->availableScopes(),
            // Present only on the single response that follows issuing a
            // credential (session flash); the plaintext is never stored.
            'issuedToken' => session('plaintext_token'),
            'urls' => [
                'toggle' => route('admin.provider.toggle'),
                'store'  => route('admin.provider.credentials.store'),
            ],
        ]);
    }

    public function toggle(Request $request): RedirectResponse
    {
        $this->installations->setProviderIntegrationEnabled((bool) $request->boolean('enabled'));

        return redirect()->route('admin.provider.index')
            ->with('success', $request->boolean('enabled')
                ? 'Provider integration enabled.'
                : 'Provider integration disabled. All provider requests will now be refused.');
    }

    public function store(IssueProviderCredentialRequest $request): RedirectResponse
    {
        $result = ProviderCredential::issue(
            label:      $request->validated('label'),
            scopes:     $request->validated('scopes'),
            createdBy:  $request->user()->id,
            expiresAt:  $request->validated('expires_at') ? \Illuminate\Support\Carbon::parse($request->validated('expires_at')) : null,
        );

        // The plaintext token is shown exactly once, via flash data, and
        // never persisted anywhere in readable form — only its hash is
        // stored. If the admin navigates away without copying it, it is
        // permanently unrecoverable, matching how this application
        // already treats every other secret.
        return redirect()->route('admin.provider.index')
            ->with('success', 'Provider credential issued.')
            ->with('plaintext_token', $result['token']);
    }

    public function revoke(ProviderCredential $credential): RedirectResponse
    {
        $credential->revoke();

        return redirect()->route('admin.provider.index')->with('success', 'Credential revoked.');
    }

    private function availableScopes(): array
    {
        return [
            'installation:read'  => 'Read installation identity',
            'health:read'        => 'Run and read health diagnostics',
            'telemetry:read'     => 'Read the latest health snapshot',
            'maintenance:cache'  => 'Clear application cache',
            'maintenance:queue'  => 'Read queue status',
            'backup:read'        => 'Read backup status',
            'maintenance:mode'   => 'Enable/disable maintenance mode',
            'maintenance:service-status' => 'Change subscription/service status',
        ];
    }
}
