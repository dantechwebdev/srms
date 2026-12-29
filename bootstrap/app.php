<?php

use App\Http\Middleware\AuthenticateProvider;
use App\Http\Middleware\AuthenticatePublicApiKey;
use App\Http\Middleware\EnforceServiceStatus;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureBootstrapLevelChosen;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/provider.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            // A second, distinct API route file — see its own docblock
            // for why this is kept structurally separate from
            // routes/provider.php rather than merged into it.
            Route::middleware('api')->group(base_path('routes/public_api.php'));
            // Nexora Control Center signed management channel (/manage/*).
            Route::middleware('api')->group(base_path('routes/manage.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind Vercel's proxy: trust X-Forwarded-* so asset/redirect URLs
        // are generated as https on the public host.
        $middleware->trustProxies(at: '*');
        // Login route is named auth.login; Laravel's default guest redirect
        // looks for route 'login' and 500s without this.
        $middleware->redirectGuestsTo(fn () => route('auth.login'));

        // Share Inertia props on every response
        $middleware->web(append: [
            SecurityHeaders::class,
            EnsureActiveUser::class,
            EnsureBootstrapLevelChosen::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role'                  => RequireRole::class,
            'force.password.change' => ForcePasswordChange::class,
            'provider'              => AuthenticateProvider::class,
            'public-api'            => AuthenticatePublicApiKey::class,
            'service.status'        => EnforceServiceStatus::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
