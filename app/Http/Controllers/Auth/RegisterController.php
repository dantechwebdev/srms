<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SchoolLevel;
use App\Services\LevelModuleService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrator registration: exactly ONE school level per account.
 *
 * Registering initializes that level's module (or is refused if the
 * module already exists — additional administrators are provisioned
 * inside the module). There is no multi-level selection and no central
 * Super Admin approving or distributing authority.
 */
class RegisterController extends Controller
{
    public function create(): Response
    {
        $initialized = SchoolLevel::whereNotNull('initialized_at')
            ->pluck('code')->all();

        return Inertia::render('Auth/Register', [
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
        // Reject any attempt to register multiple levels at once, in
        // whatever shape it arrives.
        if ($request->has('levels') || $request->has('school_level_ids')
            || is_array($request->input('level_code'))
            || is_array($request->input('school_level_id'))) {
            return back()->withErrors([
                'level_code' => 'One administrator registration establishes exactly one school level.',
            ])->withInput($request->except(['password', 'password_confirmation']));
        }

        $data = $request->validate([
            'school_name' => ['nullable', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'level_code' => ['required', 'string', Rule::in(array_keys(LevelModule::CODES))],
        ]);

        $user = $modules->registerAdministrator(
            name: $data['name'],
            email: $data['email'],
            password: $data['password'],
            levelCode: $data['level_code'],
            schoolName: $data['school_name'] ?? null,
        );

        Auth::login($user);
        $request->session()->regenerate();

        // Straight into their own module's setup wizard; setup is
        // optional/resumable and never blocks the dashboard.
        return redirect()->route('level-admin.setup')
            ->with('success', "Your {$user->schoolLevel->name} workspace is ready. "
                .'Complete setup now or skip to the dashboard and resume later.');
    }
}
