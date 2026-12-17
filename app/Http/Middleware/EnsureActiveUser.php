<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Immediately revoke an authenticated web session when its user account
 * has been deactivated. Login-time checks alone do not revoke sessions
 * that were already open when an administrator disabled an account.
 */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('auth.login')
                ->withErrors(['email' => 'Your account is inactive. Please contact the school administrator.']);
        }

        return $next($request);
    }
}
