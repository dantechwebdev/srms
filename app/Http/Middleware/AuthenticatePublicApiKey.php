<?php

namespace App\Http\Middleware;

use App\Models\PublicApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates requests to the public website API (mandate Sections
 * 13-14). Simpler than AuthenticateProvider by design — there is no scope
 * system because a public API key can only ever do one thing (read public
 * school content), and no master on/off switch, since this endpoint is
 * either useful to a school with a bespoke frontend or it is not; there
 * is no sensitive capability here to gate separately.
 *
 * Rate-limited per IP because, while the data behind this is public, the
 * endpoint is still network-reachable without a session, and unthrottled
 * endpoints are exactly the shape of thing that gets hammered.
 */
class AuthenticatePublicApiKey
{
    private const MAX_ATTEMPTS = 60;
    private const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $throttleKey = 'public-api:' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return response()->json(['error' => 'Too many requests.'], 429);
        }
        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        $header = $request->header('Authorization', '');
        if (! str_starts_with($header, 'Bearer ')) {
            return response()->json(['error' => 'Missing API key.'], 401);
        }

        $token = substr($header, 7);
        $key = PublicApiKey::where('key_prefix', substr($token, 0, 12))
            ->get()
            ->first(fn (PublicApiKey $k) => Hash::check($token, $k->key_hash));

        if (! $key || ! $key->isValid()) {
            return response()->json(['error' => 'Invalid API key.'], 401);
        }

        $key->update(['last_used_at' => now(), 'last_used_ip' => $request->ip()]);
        $request->attributes->set('public_api_key', $key);

        return $next($request);
    }
}
