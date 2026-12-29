<?php

use App\Http\Controllers\Manage\ManageController;
use App\Http\Middleware\AuthenticateManageRequest;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Nexora Control Center management API
|--------------------------------------------------------------------------
|
| Signed owner channel (HMAC-SHA256, see AuthenticateManageRequest and
| docs/NEXORA-MANAGE-API.md). Registered without the /api prefix: the
| contract paths are /manage/*. Rate-limited; fails closed (503) when
| MANAGE_API_KEY is not configured. Roster/health metadata and
| administrator/module lifecycle only — no learner or teacher data.
|
*/

Route::prefix('manage')
    ->name('manage.')
    ->middleware([AuthenticateManageRequest::class, 'throttle:60,1'])
    ->group(function () {
        Route::get('/health', [ManageController::class, 'health'])->name('health');
        Route::post('/admins/bootstrap', [ManageController::class, 'issueBootstrap'])->name('admins.bootstrap');
        Route::post('/admins/{id}/reset-bootstrap', [ManageController::class, 'resetBootstrap'])->whereNumber('id')->name('admins.reset-bootstrap');
        Route::delete('/admins/{id}', [ManageController::class, 'deleteAdmin'])->whereNumber('id')->name('admins.delete');
        Route::post('/modules/{level}/reset', [ManageController::class, 'resetModule'])->name('modules.reset');
        Route::delete('/modules/{level}', [ManageController::class, 'deleteModule'])->name('modules.delete');
        Route::put('/service-status', [ManageController::class, 'updateServiceStatus'])->name('service-status');
        Route::put('/entitlements', [ManageController::class, 'setEntitlements'])->name('entitlements');
    });
