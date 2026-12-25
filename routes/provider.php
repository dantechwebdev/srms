<?php

use App\Http\Controllers\Provider\ProviderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Provider Integration Routes
|--------------------------------------------------------------------------
|
| The secure boundary a future external Nexora Control Center uses to
| manage this single-school installation. This is NOT multi-tenancy —
| every route here operates only on this one installation's own data.
|
| Every route requires `provider:<scope>`, which (see
| AuthenticateProvider) checks the installation-wide provider-integration
| on/off switch, verifies a hashed bearer token against a specific scoped
| credential, and logs the outcome — success or denial — to
| provider_audit_logs before the request reaches its controller method.
|
| This file is registered as the `api` route group in bootstrap/app.php,
| so every route here is automatically prefixed with /api and already
| carries Laravel's default API throttling in addition to the provider
| middleware's own checks.
|
*/

Route::prefix('provider')->name('provider.')->middleware('throttle:60,1')->group(function () {
    Route::middleware('provider:installation:read')
        ->get('/identity', [ProviderController::class, 'identity'])
        ->name('identity');

    Route::middleware('provider:health:read')
        ->get('/health', [ProviderController::class, 'health'])
        ->name('health');

    Route::middleware('provider:telemetry:read')
        ->get('/telemetry', [ProviderController::class, 'telemetry'])
        ->name('telemetry');

    Route::middleware('provider:maintenance:cache')
        ->post('/maintenance/cache/clear', [ProviderController::class, 'clearCache'])
        ->name('maintenance.cache-clear');

    Route::middleware('provider:maintenance:queue')
        ->get('/maintenance/queue', [ProviderController::class, 'queueStatus'])
        ->name('maintenance.queue');

    Route::middleware('provider:backup:read')
        ->get('/backup', [ProviderController::class, 'backupStatus'])
        ->name('backup');

    Route::middleware('provider:maintenance:mode')
        ->post('/maintenance/mode', [ProviderController::class, 'setMaintenanceMode'])
        ->name('maintenance.mode');

    Route::middleware('provider:installation:read')
        ->get('/service-status', [ProviderController::class, 'serviceStatus'])
        ->name('service-status');

    Route::middleware('provider:maintenance:service-status')
        ->post('/service-status', [ProviderController::class, 'setServiceStatus'])
        ->name('service-status.set');

    Route::middleware('provider:maintenance:service-status')
        ->post('/data-export', [ProviderController::class, 'triggerDataExport'])
        ->name('data-export');
});
