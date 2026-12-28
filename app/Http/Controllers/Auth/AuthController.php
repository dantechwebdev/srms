<?php

namespace App\Http\Controllers\Auth;

use App\DTO\LoginDTO;
use App\Enums\UserRole;
use App\Exceptions\AuthenticationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $authService) {}

    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        try {
            $dto = LoginDTO::fromRequest(
                $request->validated(),
                $request->ip(),
                $request->userAgent()
            );
            $user = $this->authService->login($dto);
            $request->session()->regenerate();

            if ($user->force_password_change) {
                return redirect()->route('auth.password.change');
            }

            return redirect()->intended($this->authService->redirectRoute($user));
        } catch (AuthenticationException $e) {
            return back()
                ->withErrors(['identifier' => $e->getMessage()])
                ->withInput($request->only(['identifier', 'email']));
        }
    }

    public function logout(): RedirectResponse
    {
        $this->authService->logout();
        return redirect()->route('auth.login');
    }

    public function showChangePassword(Request $request): Response
    {
        abort_unless($request->user()->force_password_change, 403);

        return Inertia::render('Auth/ChangePassword', [
            'requiresRecovery' => $request->user()->role !== UserRole::Admin,
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->authService->updatePassword(
            $request->user(),
            $data['password'],
            $data['recovery_method'] ?? null,
            $data['recovery_contact'] ?? null,
        );

        if ($request->user()->isBootstrapAdministrator()) {
            return redirect()->route('auth.level.choose')
                ->with('success', 'Password updated. Now choose your school level — it will be locked to your account.');
        }

        return redirect()->intended($this->authService->redirectRoute($request->user()))
            ->with('success', 'Account activated. Password updated and recovery contact saved. The recovery contact is not verified yet.');
    }
}
