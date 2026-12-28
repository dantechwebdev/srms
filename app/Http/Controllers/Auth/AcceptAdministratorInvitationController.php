<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdministratorInvitation;
use App\Services\AdministratorInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guest accept page for a module-administrator invitation. The token
 * is the credential (hashed at rest, single-use, expiring); the module
 * and email come from the invitation record, never from the request.
 * The invitee sets their own name and password — no temporary password
 * and no forced change — and is signed straight into that module.
 */
class AcceptAdministratorInvitationController extends Controller
{
    public function create(string $token, AdministratorInvitationService $invitations): Response
    {
        $invitation = $invitations->findByToken($token);

        return Inertia::render('Auth/AcceptInvitation', [
            'token' => $token,
            'invitation' => $invitation && $invitation->isPending() ? [
                'email' => $invitation->email,
                'module_name' => $invitation->schoolLevel->name,
                'expires_at' => $invitation->expires_at->format('j F Y, g:i a'),
            ] : null,
            'invalidReason' => $invitation && $invitation->isPending()
                ? null
                : $this->invalidReason($invitation),
        ]);
    }

    public function store(Request $request, string $token, AdministratorInvitationService $invitations): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $invitations->accept(
            token: $token,
            name: $data['name'],
            email: $data['email'],
            password: $data['password'],
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('level-admin.dashboard')
            ->with('success', "Welcome — you are now an administrator of the {$user->schoolLevel->name} module. "
                ."Your login ID is {$user->login_id}.");
    }

    private function invalidReason(?AdministratorInvitation $invitation): string
    {
        return match ($invitation?->effectiveStatus()) {
            AdministratorInvitation::STATUS_ACCEPTED
                => 'This invitation has already been used. Sign in with your account instead.',
            AdministratorInvitation::STATUS_REVOKED
                => 'This invitation has been revoked. Ask the administrator who invited you for a new one.',
            AdministratorInvitation::STATUS_EXPIRED
                => 'This invitation has expired. Ask the administrator who invited you to send a new one.',
            default
                => 'This invitation link is not valid. Check the link, or ask the administrator who invited you to resend it.',
        };
    }
}
