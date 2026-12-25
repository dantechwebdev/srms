<?php

use App\Http\Controllers\ProfileImageController;
use App\Http\Middleware\EnforceServiceStatus;
use App\Http\Middleware\ForcePasswordChange;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Profile images: student/teacher passports + school logo
|--------------------------------------------------------------------------
|
| Required from routes/web.php (one line: require __DIR__.'/images.php';).
| Deliberately NOT under the admin prefix: level admins manage photos
| for their own level and teachers manage their own, so authorization is
| enforced per-record in ProfileImageController/ProfileImageService.
| The logo is public branding (it already renders on the public school
| website), so its serving route is public; managing it is admin-only.
|
*/

Route::middleware(['auth', ForcePasswordChange::class, EnforceServiceStatus::class])->group(function () {
    Route::post('/students/{student}/photo', [ProfileImageController::class, 'storeStudentPhoto'])->name('students.photo.store');
    Route::delete('/students/{student}/photo', [ProfileImageController::class, 'destroyStudentPhoto'])->name('students.photo.destroy');
    Route::get('/students/{student}/photo', [ProfileImageController::class, 'showStudentPhoto'])->name('students.photo.show');

    Route::post('/teachers/{teacher}/photo', [ProfileImageController::class, 'storeTeacherPhoto'])->name('teachers.photo.store');
    Route::delete('/teachers/{teacher}/photo', [ProfileImageController::class, 'destroyTeacherPhoto'])->name('teachers.photo.destroy');
    Route::get('/teachers/{teacher}/photo', [ProfileImageController::class, 'showTeacherPhoto'])->name('teachers.photo.show');

    Route::post('/admin/settings/logo', [ProfileImageController::class, 'storeLogo'])->name('admin.settings.logo.store');
    Route::delete('/admin/settings/logo', [ProfileImageController::class, 'destroyLogo'])->name('admin.settings.logo.destroy');
});

Route::get('/school-logo', [ProfileImageController::class, 'showLogo'])->name('school.logo');
