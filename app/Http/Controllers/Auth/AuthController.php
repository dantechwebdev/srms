<?php

namespace App\Http\Controllers\Auth;

use App\DTO\LoginDTO;
use App\Exceptions\AuthenticationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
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

    public function showChangePassword(): Response
    {
        return Inertia::render('Auth/ChangePassword');
    }

    public function changePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $this->authService->updatePassword($request->user(), $request->validated('password'));

        return redirect()->intended($this->authService->redirectRoute($request->user()))
            ->with('success', 'Password updated successfully.');
    }
}
