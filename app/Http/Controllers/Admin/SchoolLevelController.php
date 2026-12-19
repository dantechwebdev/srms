<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolLevel;
use App\Services\LevelAdminAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class SchoolLevelController extends Controller
{
    public function index(): Response
    {
        $levels = SchoolLevel::with('users')->orderBy('sort_order')->get()->map(fn (SchoolLevel $level) => [
            'id' => $level->id,
            'code' => $level->code,
            'name' => $level->name,
            'is_active' => $level->is_active,
            'admin' => $level->users->first()
                ? [
                    'name' => $level->users->first()->name,
                    'login_id' => $level->users->first()->login_id,
                    'is_active' => $level->users->first()->is_active,
                    'recovery_method' => $level->users->first()->recovery_method,
                    'recovery_contact' => $level->users->first()->recovery_contact,
                    'recovery_verified_at' => $level->users->first()->recovery_verified_at,
                    'account_activated_at' => $level->users->first()->account_activated_at,
                ]
                : null,
        ]);

        return Inertia::render('Admin/SchoolLevels/Index', ['levels' => $levels]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'levels' => ['present', 'array'],
            'levels.*' => ['string', Rule::in(['nursery', 'primary', 'secondary'])],
        ]);

        $selected = collect($data['levels'])->unique()->values();

        DB::transaction(function () use ($selected): void {
            foreach (SchoolLevel::all() as $level) {
                $shouldBeActive = $selected->contains($level->code);

                if (! $shouldBeActive && $level->users()->exists()) {
                    throw ValidationException::withMessages([
                        'levels' => "{$level->name} cannot be disabled while a Level Admin account is assigned.",
                    ]);
                }

                $level->update(['is_active' => $shouldBeActive]);
            }
        });

        return back()->with('success', 'School levels updated.');
    }

    public function storeAdmin(Request $request, LevelAdminAccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'school_level_id' => ['required', 'integer', 'exists:school_levels,id'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        try {
            $level = SchoolLevel::findOrFail($data['school_level_id']);
            $creation = $accounts->create($level, $data['name']);

            return back()->with('success',
                "Level Admin created for {$level->name}.\n\nLogin ID: {$creation->loginId}\nTemporary password: {$creation->temporaryPassword}\n\nCopy these credentials now. The temporary password will not be shown again and must be changed on first login."
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }
}
