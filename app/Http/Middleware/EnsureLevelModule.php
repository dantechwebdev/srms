<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Support\LevelModule;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Establishes the active level-module context for a request from the
 * authenticated account only. Any client-supplied level selection
 * (query, form field, header) is ignored — an administrator cannot
 * switch into another level's workspace.
 *
 * Module administrators must belong to an initialized module.
 * Teachers/learners must belong to a level (derived from their user,
 * teacher or learner record); legacy accounts without one are denied
 * module workspaces rather than granted unscoped access.
 */
class EnsureLevelModule
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('auth.login');
        }

        $levelId = LevelModule::levelIdFor($user);
        $level = $levelId ? SchoolLevel::find($levelId) : null;

        if ($user->role === UserRole::LevelAdmin) {
            abort_unless(
                $level !== null && $level->is_active && $level->isInitialized(),
                403,
                'Your school-level module is not initialized.'
            );
        } elseif (in_array($user->role, [UserRole::Teacher, UserRole::Student], true)) {
            abort_unless(
                $level !== null,
                403,
                'Your account is not assigned to a school-level module.'
            );
        } else {
            abort(403, 'You do not have permission to access this area.');
        }

        // Server-established context; never read back from the client.
        $request->attributes->set('level_module', $level);
        $request->session()->put('active_level_id', $level->id);

        return $next($request);
    }
}
