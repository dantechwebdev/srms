<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->force_password_change) {
            $changeRoute = route('auth.password.change');

            if ($request->url() !== $changeRoute) {
                return redirect($changeRoute)
                    ->with('warning', 'You must change your password before continuing.');
            }
        }

        return $next($request);
    }
}
