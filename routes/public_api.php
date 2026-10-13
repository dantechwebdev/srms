<?php

use App\Http\Controllers\Public\PublicApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Website API Routes
|--------------------------------------------------------------------------
|
| Mandate Sections 13-14: "Public Website → API → SMS backend", for a
| bespoke/external school website frontend to consume the same content
| the managed public website page (routes/web.php, WebsiteController)
| shows. This is a DIFFERENT trust boundary from routes/provider.php:
| this authenticates a public-facing website, not Nexora support staff,
| and every field returned is identical to what an anonymous visitor to
| the managed website already sees — there is no path from here into
| student, staff, financial, or any other authenticated-only data.
|
| Registered separately from routes/provider.php (both under /api) so the
| two trust boundaries stay structurally distinct rather than sharing one
| file and one set of scopes that mean different things to different
| callers.
|
*/

Route::prefix('api/public/v1')->middleware('public-api')->group(function () {
    Route::get('/school', [PublicApiController::class, 'school']);
    Route::get('/news', [PublicApiController::class, 'news']);
});
