<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LevelModuleService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrators of the caller's own module. Additional administrators
 * are provisioned here, inside the level boundary — an administrator
 * can neither see nor create administrators of another level, and no
 * central approval step exists.
 */
class AdministratorController extends Controller
{
    public function index(Request $request): Response
    {
        $level = $request->attributes->get('level_module');

        $administrators = User::where('role', UserRole::LevelAdmin)
            ->where('school_level_id', $level->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'login_id', 'is_active', 'last_login_at', 'created_at'])
            ->map(fn (User $admin) => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'login_id' => $admin->login_id,
                'is_active' => $admin->is_active,
                'is_you' => $admin->id === $request->user()->id,
                'last_login_at' => $admin->last_login_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/Administrators/Index', [
            'schoolLevel' => ['id' => $level->id, 'code' => $level->code, 'name' => $level->name],
            'administrators' => $administrators,
        ]);
    }

    public function store(Request $request, LevelModuleService $modules): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            // Accepted only to reject mismatches explicitly; the level
            // always comes from the authenticated administrator.
            'school_level_id' => ['nullable', 'integer'],
        ]);

        $creation = $modules->provisionAdministrator(
            actor: $request->user(),
            name: $data['name'],
            email: $data['email'] ?? null,
            requestedLevelId: $data['school_level_id'] ?? null,
        );

        $levelName = LevelModule::CODES[$request->user()->schoolLevel->code] ?? 'your level';

        return back()->with('success',
            "{$levelName} administrator created.\n\nLogin ID: {$creation->loginId}\n"
            ."Temporary password: {$creation->temporaryPassword}\n\n"
            .'Copy these credentials now. The temporary password will not be shown again and must be changed on first login.'
        );
    }
}
