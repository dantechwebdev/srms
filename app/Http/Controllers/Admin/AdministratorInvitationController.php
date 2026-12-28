<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdministratorInvitation;
use App\Services\AdministratorInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Email invitations for additional administrators of the caller's own
 * module. The module is derived from the authenticated administrator
 * server-side; another module's invitations are invisible (404) and
 * can neither be resent nor revoked from here.
 */
class AdministratorInvitationController extends Controller
{
    public function store(Request $request, AdministratorInvitationService $invitations): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            // Accepted only to reject mismatches explicitly; the level
            // always comes from the authenticated administrator.
            'school_level_id' => ['nullable', 'integer'],
        ]);

        $result = $invitations->invite(
            actor: $request->user(),
            email: $data['email'],
            requestedLevelId: $data['school_level_id'] ?? null,
        );

        return $this->flashMailResult($result, 'Invitation created');
    }

    public function resend(Request $request, AdministratorInvitation $invitation, AdministratorInvitationService $invitations): RedirectResponse
    {
        try {
            $result = $invitations->resend($request->user(), $invitation);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return $this->flashMailResult($result, 'Invitation resent');
    }

    public function revoke(Request $request, AdministratorInvitation $invitation, AdministratorInvitationService $invitations): RedirectResponse
    {
        try {
            $invitations->revoke($request->user(), $invitation);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Invitation for {$invitation->email} revoked. Its link no longer works.");
    }

    /** Invite exists either way; say plainly whether the email went out. */
    private function flashMailResult(array $result, string $prefix): RedirectResponse
    {
        $invitation = $result['invitation'];

        if ($result['mail'] === 'sent') {
            return back()->with('success',
                "{$prefix}: an accept link was emailed to {$invitation->email}. "
                ."It expires {$invitation->expires_at->format('j F Y, g:i a')} and can be used once.");
        }

        return back()->with('warning',
            "{$prefix} for {$invitation->email}, but the email could not be sent. "
            .'The invitation is pending below — use Resend to try again.');
    }
}
