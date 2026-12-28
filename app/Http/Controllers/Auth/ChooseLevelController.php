<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SchoolLevel;
use App\Services\LevelModuleService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * First-login level selection for a bootstrap administrator.
 *
 * The system issued one login credential without knowing the account's
 * level. Here the holder chooses exactly ONE level; it is locked to
 * the account server-side until the account is deleted. Choosing an
 * uninitialized level initializes that module; choosing an initialized
 * level joins it as an additional administrator. There is no switch
 * endpoint and no way back into this screen once chosen.
 */
class ChooseLevelController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user()->refresh();

        if (! $user->isBootstrapAdministrator()) {
            return redirect()->route('level-admin.dashboard');
        }

        if ($user->force_password_change) {
            return redirect()->route('auth.password.change');
        }

        $initialized = SchoolLevel::whereNotNull('initialized_at')
            ->pluck('code')->all();

        return Inertia::render('Auth/ChooseLevel', [
            'levels' => collect(LevelModule::CODES)
                ->map(fn (string $name, string $code) => [
                    'code' => $code,
                    'name' => $name,
                    'learner_term_plural' => LevelModule::learnerTerm($code, true),
                    'initialized' => in_array($code, $initialized, true),
                ])->values(),
        ]);
    }

    public function store(Request $request, LevelModuleService $modules): RedirectResponse
    {
        $user = $request->user()->refresh();

        abort_unless($user->isBootstrapAdministrator(), 403,
            'Your school level is already set and cannot be changed.');

        if ($user->force_password_change) {
            return redirect()->route('auth.password.change');
        }

        // Exactly one level, in whatever shape a tampered payload takes.
        if ($request->has('levels') || $request->has('school_level_ids')
            || is_array($request->input('level_code'))
            || is_array($request->input('school_level_id'))) {
            return back()->withErrors([
                'level_code' => 'Choose exactly one school level. It will be locked to your account.',
            ]);
        }

        $data = $request->validate([
            'level_code' => ['required', 'string', Rule::in(array_keys(LevelModule::CODES))],
        ]);

        $user = $modules->chooseLevelForBootstrap($user, $data['level_code']);
        $request->session()->regenerate();

        return redirect()->route('level-admin.setup')
            ->with('success', "Your {$user->schoolLevel->name} workspace is ready. "
                ."Your account now administers {$user->schoolLevel->name} only. "
                .'Complete setup now or skip to the dashboard and resume later.');
    }
}
