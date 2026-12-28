<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A bootstrap administrator (issued login credential, no level yet)
 * may reach ONLY the forced password change, the first-login level
 * choice, and logout. Every other authenticated route redirects back
 * to the pending step, so the account holds no workspace access until
 * exactly one level is chosen and locked to it.
 *
 * Order: password change first (the issued credential is temporary),
 * then level choice.
 */
class EnsureBootstrapLevelChosen
{
    private const ALLOWED_ROUTES = [
        'auth.password.change',
        'auth.password.change.submit',
        'auth.level.choose',
        'auth.level.choose.submit',
        'auth.logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Bootstrap state changes mid-session (password change, level
        // choice); never trust a cached user instance for the gate.
        if ($user && $user->bootstrap_pending_at !== null) {
            $user->refresh();
        }

        if (! $user || ! $user->isBootstrapAdministrator()) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        if ($user->force_password_change) {
            return redirect()->route('auth.password.change')
                ->with('warning', 'Change your temporary password, then choose your school level.');
        }

        return redirect()->route('auth.level.choose')
            ->with('warning', 'Choose your school level to finish setting up your administrator account.');
    }
}
