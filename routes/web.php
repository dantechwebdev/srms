<?php

use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\AdmissionController;
use App\Http\Controllers\Admin\TransferController;
use App\Http\Controllers\Admin\ClassController;
use App\Http\Controllers\Admin\CmsController;
use App\Http\Controllers\Admin\PinController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\MailTestController;
use App\Http\Controllers\Admin\NurseryFrameworkController;
use App\Http\Controllers\Admin\NurseryAdminController;
use App\Http\Controllers\Admin\PrimaryAdminController;
use App\Http\Controllers\Admin\SecondaryAdminController;
use App\Http\Controllers\Admin\TimetableController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Controllers\Admin\ReportCardController;
use App\Http\Controllers\Admin\ReportStudioController;
use App\Http\Controllers\StudentReportsController;
use App\Http\Controllers\Admin\ResultController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\FeeController;
use App\Http\Controllers\Admin\ProviderSettingsController;
use App\Http\Controllers\Admin\DataExportController;
use App\Http\Controllers\Admin\WebsiteSettingsController;
use App\Http\Controllers\Public\WebsiteController as PublicWebsiteController;
use App\Http\Controllers\LevelAdmin\DashboardController as LevelAdminDashboardController;
use App\Http\Controllers\LevelAdmin\StudentController as LevelAdminStudentController;
use App\Http\Controllers\LevelAdmin\TeacherAssignmentController as LevelAdminTeacherAssignmentController;
use App\Http\Controllers\LevelAdmin\CalendarController as LevelAdminCalendarController;
use App\Http\Controllers\LevelAdmin\FeeReminderController as LevelAdminFeeReminderController;
use App\Http\Controllers\LevelAdmin\SetupController as LevelAdminSetupController;
use App\Http\Controllers\OpsReviewController;
use App\Http\Controllers\Teacher\OpsController as TeacherOpsController;
use App\Http\Controllers\Teacher\AttendanceController as TeacherAttendanceController;
use App\Http\Controllers\Teacher\NurseryObservationController;
use App\Http\Controllers\Teacher\NurseryWorkspaceController;
use App\Http\Controllers\Teacher\PrimaryWorkspaceController;
use App\Http\Controllers\Teacher\SecondaryWorkspaceController;
use App\Http\Controllers\Teacher\TimetableController as TeacherTimetableController;
use App\Http\Controllers\Portal\StudentTimetableController;
use App\Http\Controllers\Teacher\ResultEntryController as TeacherResultEntryController;
use App\Http\Controllers\Teacher\ReportingController as TeacherReportingController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\AcademicCalendarController;
use App\Http\Controllers\Admin\AdministratorController;
use App\Http\Controllers\Admin\AdministratorInvitationController;
use App\Http\Controllers\Auth\AcceptAdministratorInvitationController;
use App\Http\Controllers\Admin\StudentDashboardController;
use App\Http\Controllers\Admin\TeacherDashboardController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\TeacherController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ChooseLevelController;
use App\Http\Middleware\EnforceServiceStatus;
use App\Http\Middleware\EnsureLevelModule;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication Routes (public)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login.submit');

    // Administrator registration: exactly one school level per account.
    // Registering initializes that level's module; an already-initialized
    // module refuses public registration (provision inside the module).
    Route::get('/register', [RegisterController::class, 'create'])->name('auth.register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('auth.register.submit');

    // Password reset (broker tokens; generic anti-enumeration responses)
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('password.update');

    // Accept an email invitation to administer one level module. The
    // token is the credential; module/email come from the invitation.
    Route::get('/administrator-invitations/{token}', [AcceptAdministratorInvitationController::class, 'create'])
        ->name('administrator-invitations.accept');
    Route::post('/administrator-invitations/{token}', [AcceptAdministratorInvitationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('administrator-invitations.accept.submit');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // First-login level selection for a bootstrap administrator: the
    // one place a level is chosen for an issued credential. Locked
    // server-side afterwards; no switch route exists.
    Route::get('/choose-level', [ChooseLevelController::class, 'create'])->name('auth.level.choose');
    Route::post('/choose-level', [ChooseLevelController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('auth.level.choose.submit');

    Route::get('/change-password', [AuthController::class, 'showChangePassword'])->name('auth.password.change');
    Route::post('/change-password', [AuthController::class, 'changePassword'])->name('auth.password.change.submit');
});

// DocumentPolicy decides whether the authenticated owner, teacher,
// or other permitted user may download a specific private document.
Route::middleware(['auth', ForcePasswordChange::class, EnforceServiceStatus::class])
    ->get('/documents/{document}/download', [DocumentController::class, 'download'])
    ->name('documents.download');

/*
|--------------------------------------------------------------------------
| Module Administrator Routes (one school level)
|--------------------------------------------------------------------------
*/
// Module operational workspace: the administrator of exactly one
// school level. Every query inside is level-scoped server-side
// (EnsureLevelModule + LevelScoped global scopes).
Route::middleware(['auth', ForcePasswordChange::class, RequireRole::class . ':level_admin', EnsureLevelModule::class, EnforceServiceStatus::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // School setup wizard + bulk CSV import (P0 end-to-end flows)
        Route::get('/setup', [SetupController::class, 'index'])->name('setup');
        Route::post('/setup/steps/{step}/skip', [SetupController::class, 'skipStep'])->name('setup.steps.skip');
        Route::delete('/setup/steps/{step}/skip', [SetupController::class, 'unskipStep'])->name('setup.steps.unskip');
        Route::post('/setup/dismiss-prompt', [SetupController::class, 'dismissPrompt'])->name('setup.dismiss-prompt');
        Route::get('/ops', [OpsReviewController::class, 'index'])->name('ops.index');
        Route::post('/ops/corrections/{correction}/decide', [OpsReviewController::class, 'decideCorrection'])->name('ops.corrections.decide');
        Route::post('/ops/issues/{issue}/decide', [OpsReviewController::class, 'decideIssue'])->name('ops.issues.decide');
        Route::post('/ops/submissions/{submission}/return', [OpsReviewController::class, 'returnSubmission'])->name('ops.submissions.return');
        Route::post('/ops/submissions/{submission}/approve', [OpsReviewController::class, 'approveSubmission'])->name('ops.submissions.approve');
        Route::post('/ops/submissions/{submission}/under-review', [OpsReviewController::class, 'startReviewSubmission'])->name('ops.submissions.under-review');
        Route::post('/ops/submissions/{submission}/publish', [OpsReviewController::class, 'publishSubmission'])->name('ops.submissions.publish');
        Route::post('/ops/submissions/{submission}/lock', [OpsReviewController::class, 'lockSubmission'])->name('ops.submissions.lock');
        Route::post('/ops/submissions/{submission}/reopen', [OpsReviewController::class, 'reopenSubmission'])->name('ops.submissions.reopen');
        Route::post('/ops/preparations/{preparation}/return', [OpsReviewController::class, 'returnPreparation'])->name('ops.preparations.return');
        Route::post('/ops/preparations/{preparation}/approve', [OpsReviewController::class, 'approvePreparation'])->name('ops.preparations.approve');
        // Unified report pipeline: individual + bulk admin stages and
        // reporting configuration (suggestions/categories/scales).
        Route::post('/ops/pipeline/{preparation}/transition', [OpsReviewController::class, 'transitionPipeline'])->name('ops.pipeline.transition');
        Route::post('/ops/pipeline/bulk', [OpsReviewController::class, 'bulkPipeline'])->name('ops.pipeline.bulk');
        Route::post('/ops/reporting-config', [OpsReviewController::class, 'saveReportingConfig'])->name('ops.reporting-config');
        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::get('/import/template/{entity}', [ImportController::class, 'template'])->name('import.template');
        Route::post('/import/preview', [ImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/confirm', [ImportController::class, 'confirm'])->name('import.confirm');

        // SMTP connectivity probe (no shell access on serverless hosting)
        Route::post('/mail-test', [MailTestController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('mail-test');

        // Administrators of this module only (provisioned in-level).
        Route::get('/administrators', [AdministratorController::class, 'index'])->name('administrators.index');
        Route::post('/administrators', [AdministratorController::class, 'store'])->name('administrators.store');

        // Email invitations for additional administrators of this
        // module (in addition to direct provisioning above).
        Route::post('/administrators/invitations', [AdministratorInvitationController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('administrators.invitations.store');
        Route::post('/administrators/invitations/{invitation}/resend', [AdministratorInvitationController::class, 'resend'])
            ->middleware('throttle:10,1')
            ->name('administrators.invitations.resend');
        Route::delete('/administrators/invitations/{invitation}', [AdministratorInvitationController::class, 'revoke'])
            ->name('administrators.invitations.revoke');

        // Nursery milestone framework: learning areas, milestones and
        // term-summary review. Nursery module only (controller 404s for
        // other modules; LevelScoped binding hides cross-module records).
        // Nursery admin hub (Phase A). Nursery module only inside the
        // controller (404 otherwise), except transition decisions which
        // belong to the Primary administrator.
        Route::prefix('nursery')->name('nursery.')->group(function () {
            Route::get('/', [NurseryAdminController::class, 'index'])->name('index');
            Route::post('/sessions', [NurseryAdminController::class, 'storeSession'])->name('sessions.store');
            Route::post('/sessions/{session}/activate', [NurseryAdminController::class, 'activateSession'])->name('sessions.activate');
            Route::post('/sessions/{session}/close', [NurseryAdminController::class, 'closeSession'])->name('sessions.close');
            Route::post('/terms', [NurseryAdminController::class, 'storeTerm'])->name('terms.store');
            Route::put('/terms/{term}', [NurseryAdminController::class, 'updateTerm'])->name('terms.update');
            Route::post('/terms/{term}/activate', [NurseryAdminController::class, 'activateTerm'])->name('terms.activate');
            Route::post('/terms/{term}/close', [NurseryAdminController::class, 'closeTerm'])->name('terms.close');
            Route::post('/events', [NurseryAdminController::class, 'storeEvent'])->name('events.store');
            Route::put('/events/{event}', [NurseryAdminController::class, 'updateEvent'])->name('events.update');
            Route::delete('/events/{event}', [NurseryAdminController::class, 'destroyEvent'])->name('events.destroy');
            Route::post('/classes/ensure', [NurseryAdminController::class, 'ensureClasses'])->name('classes.ensure');
            Route::post('/classes/{class}/availability', [NurseryAdminController::class, 'classAvailability'])->name('classes.availability');
            Route::post('/classes/{class}/allocate-teacher', [NurseryAdminController::class, 'allocateTeacher'])->name('classes.allocate-teacher');
            Route::post('/curriculum', [NurseryAdminController::class, 'storeCurriculum'])->name('curriculum.store');
            Route::put('/curriculum/{topic}', [NurseryAdminController::class, 'updateCurriculum'])->name('curriculum.update');
            Route::delete('/curriculum/{topic}', [NurseryAdminController::class, 'destroyCurriculum'])->name('curriculum.destroy');
            Route::post('/assessment-components', [NurseryAdminController::class, 'storeComponent'])->name('components.store');
            Route::delete('/assessment-components/{component}', [NurseryAdminController::class, 'destroyComponent'])->name('components.destroy');
            Route::post('/rating-options', [NurseryAdminController::class, 'storeRatingOption'])->name('ratings.store');
            Route::delete('/rating-options/{option}', [NurseryAdminController::class, 'destroyRatingOption'])->name('ratings.destroy');
            Route::post('/pupils/{student}/status', [NurseryAdminController::class, 'pupilStatus'])->name('pupils.status');
            Route::post('/rollover', [NurseryAdminController::class, 'rollover'])->name('rollover');
            Route::post('/pupils/{student}/transition', [NurseryAdminController::class, 'requestTransition'])->name('pupils.transition');
            Route::post('/transitions/{transition}/decide', [NurseryAdminController::class, 'decideTransition'])->name('transitions.decide');
            Route::post('/settings', [NurseryAdminController::class, 'updateSettings'])->name('settings.update');
            Route::get('/report', [NurseryAdminController::class, 'report'])->name('report');
            Route::post('/correction-requests/{correctionRequest}/decide', [NurseryAdminController::class, 'decideCorrectionRequest'])->name('correction-requests.decide');
            Route::post('/attendance/register-state', [NurseryAdminController::class, 'registerState'])->name('attendance.register-state');
            Route::get('/rollover/preview', [NurseryAdminController::class, 'rolloverPreview'])->name('rollover.preview');
        });

        // Primary admin hub (Phase A). Primary module only inside the
        // controller (404 otherwise), except P6→Secondary transition
        // decisions which belong to the Secondary administrator.
        // Primary has ONE class teacher per stream teaching all
        // configured subjects — no subject-teacher allocation routes.
        Route::prefix('primary')->name('primary.')->group(function () {
            Route::get('/', [PrimaryAdminController::class, 'index'])->name('index');
            Route::post('/sessions', [PrimaryAdminController::class, 'storeSession'])->name('sessions.store');
            Route::post('/sessions/{session}/activate', [PrimaryAdminController::class, 'activateSession'])->name('sessions.activate');
            Route::post('/sessions/{session}/close', [PrimaryAdminController::class, 'closeSession'])->name('sessions.close');
            Route::post('/terms', [PrimaryAdminController::class, 'storeTerm'])->name('terms.store');
            Route::put('/terms/{term}', [PrimaryAdminController::class, 'updateTerm'])->name('terms.update');
            Route::post('/terms/{term}/activate', [PrimaryAdminController::class, 'activateTerm'])->name('terms.activate');
            Route::post('/terms/{term}/close', [PrimaryAdminController::class, 'closeTerm'])->name('terms.close');
            Route::post('/events', [PrimaryAdminController::class, 'storeEvent'])->name('events.store');
            Route::put('/events/{event}', [PrimaryAdminController::class, 'updateEvent'])->name('events.update');
            Route::delete('/events/{event}', [PrimaryAdminController::class, 'destroyEvent'])->name('events.destroy');
            Route::post('/classes/ensure', [PrimaryAdminController::class, 'ensureClasses'])->name('classes.ensure');
            Route::post('/classes', [PrimaryAdminController::class, 'storeClass'])->name('classes.store');
            Route::put('/classes/{class}', [PrimaryAdminController::class, 'updateClass'])->name('classes.update');
            Route::post('/classes/{class}/streams', [PrimaryAdminController::class, 'storeStream'])->name('classes.streams.store');
            Route::post('/classes/{class}/availability', [PrimaryAdminController::class, 'classAvailability'])->name('classes.availability');
            Route::post('/classes/{class}/allocate-class-teacher', [PrimaryAdminController::class, 'allocateClassTeacher'])->name('classes.allocate-class-teacher');
            Route::post('/classes/{class}/subject-config', [PrimaryAdminController::class, 'configureClassSubject'])->name('classes.subject-config');
            Route::post('/curriculum', [PrimaryAdminController::class, 'storeCurriculum'])->name('curriculum.store');
            Route::put('/curriculum/{topic}', [PrimaryAdminController::class, 'updateCurriculum'])->name('curriculum.update');
            Route::delete('/curriculum/{topic}', [PrimaryAdminController::class, 'destroyCurriculum'])->name('curriculum.destroy');
            Route::post('/assessment-components', [PrimaryAdminController::class, 'storeComponent'])->name('components.store');
            Route::delete('/assessment-components/{component}', [PrimaryAdminController::class, 'destroyComponent'])->name('components.destroy');
            Route::post('/teachers/{teacher}/status', [PrimaryAdminController::class, 'teacherStatus'])->name('teachers.status');
            Route::post('/pupils/{student}/status', [PrimaryAdminController::class, 'pupilStatus'])->name('pupils.status');
            Route::post('/pupils/{student}/transfer', [PrimaryAdminController::class, 'pupilTransfer'])->name('pupils.transfer');
            Route::post('/pupils/{student}/return', [PrimaryAdminController::class, 'pupilReturn'])->name('pupils.return');
            Route::post('/rollover', [PrimaryAdminController::class, 'rollover'])->name('rollover');
            Route::post('/exam-timetable', [PrimaryAdminController::class, 'storeExamTimetable'])->name('exam-timetable.store');
            Route::put('/exam-timetable/{entry}', [PrimaryAdminController::class, 'updateExamTimetable'])->name('exam-timetable.update');
            Route::delete('/exam-timetable/{entry}', [PrimaryAdminController::class, 'destroyExamTimetable'])->name('exam-timetable.destroy');
            Route::get('/classes/{class}/promotion-preview', [PrimaryAdminController::class, 'promotionPreview'])->name('promotion.preview');
            Route::post('/classes/{class}/promotion', [PrimaryAdminController::class, 'applyPromotion'])->name('promotion.apply');
            Route::post('/pupils/{student}/transition', [PrimaryAdminController::class, 'requestTransition'])->name('pupils.transition');
            Route::post('/transitions/{transition}/decide', [PrimaryAdminController::class, 'decideTransition'])->name('transitions.decide');
            Route::post('/announcements', [PrimaryAdminController::class, 'storeAnnouncement'])->name('announcements.store');
            Route::get('/exam-sessions/{session}/report-cards/pdf', [PrimaryAdminController::class, 'wholeClassReportCards'])->name('report-cards.whole-class');
            Route::post('/exam-sessions/{session}/report-cards/publish', [PrimaryAdminController::class, 'publishReportCards'])->name('report-cards.publish');
            Route::post('/report-cards/affective', [PrimaryAdminController::class, 'saveAffectiveRatings'])->name('report-cards.affective');
            Route::post('/correction-requests/{correctionRequest}/decide', [PrimaryAdminController::class, 'decideCorrectionRequest'])->name('correction-requests.decide');
            Route::post('/attendance/register-state', [PrimaryAdminController::class, 'registerState'])->name('attendance.register-state');
            Route::post('/settings', [PrimaryAdminController::class, 'updateSettings'])->name('settings.update');
            Route::get('/report', [PrimaryAdminController::class, 'report'])->name('report');
        });

        // Secondary admin hub (Phase 1 B/C). Secondary module only
        // inside the controller (404 otherwise). One module, Junior
        // (JSS1-3) + Senior (SS1-3) sections, student terminology.
        // Class teacher is distinct from subject teachers: appointment
        // allocates no subject and grants no result entry.
        Route::prefix('secondary')->name('secondary.')->group(function () {
            Route::get('/', [SecondaryAdminController::class, 'index'])->name('index');
            Route::post('/sessions', [SecondaryAdminController::class, 'storeSession'])->name('sessions.store');
            Route::post('/sessions/{session}/activate', [SecondaryAdminController::class, 'activateSession'])->name('sessions.activate');
            Route::post('/sessions/{session}/close', [SecondaryAdminController::class, 'closeSession'])->name('sessions.close');
            Route::post('/terms', [SecondaryAdminController::class, 'storeTerm'])->name('terms.store');
            Route::put('/terms/{term}', [SecondaryAdminController::class, 'updateTerm'])->name('terms.update');
            Route::post('/terms/{term}/activate', [SecondaryAdminController::class, 'activateTerm'])->name('terms.activate');
            Route::post('/terms/{term}/close', [SecondaryAdminController::class, 'closeTerm'])->name('terms.close');
            Route::post('/events', [SecondaryAdminController::class, 'storeEvent'])->name('events.store');
            Route::put('/events/{event}', [SecondaryAdminController::class, 'updateEvent'])->name('events.update');
            Route::delete('/events/{event}', [SecondaryAdminController::class, 'destroyEvent'])->name('events.destroy');
            Route::post('/classes/ensure', [SecondaryAdminController::class, 'ensureClasses'])->name('classes.ensure');
            Route::post('/classes/register', [SecondaryAdminController::class, 'registerClass'])->name('classes.register');
            Route::post('/classes', [SecondaryAdminController::class, 'storeClass'])->name('classes.store');
            Route::put('/classes/{class}', [SecondaryAdminController::class, 'updateClass'])->name('classes.update');
            Route::post('/classes/{class}/streams', [SecondaryAdminController::class, 'storeStream'])->name('classes.streams.store');
            Route::put('/streams/{stream}', [SecondaryAdminController::class, 'updateStream'])->name('streams.update');
            Route::post('/classes/{class}/availability', [SecondaryAdminController::class, 'classAvailability'])->name('classes.availability');
            Route::post('/classes/{class}/allocate-class-teacher', [SecondaryAdminController::class, 'allocateClassTeacher'])->name('classes.allocate-class-teacher');
            Route::post('/students', [SecondaryAdminController::class, 'registerStudent'])->name('students.store');
            Route::post('/students/{student}/status', [SecondaryAdminController::class, 'studentStatus'])->name('students.status');
            Route::post('/students/{student}/transfer', [SecondaryAdminController::class, 'studentTransfer'])->name('students.transfer');
            Route::post('/rollover', [SecondaryAdminController::class, 'rollover'])->name('rollover');
            Route::post('/subjects', [SecondaryAdminController::class, 'storeSubject'])->name('subjects.store');
            Route::post('/classes/{class}/subject-config', [SecondaryAdminController::class, 'configureClassSubject'])->name('classes.subject-config');
            Route::post('/curriculum', [SecondaryAdminController::class, 'storeCurriculum'])->name('curriculum.store');
            Route::put('/curriculum/{topic}', [SecondaryAdminController::class, 'updateCurriculum'])->name('curriculum.update');
            Route::delete('/curriculum/{topic}', [SecondaryAdminController::class, 'destroyCurriculum'])->name('curriculum.destroy');
            Route::post('/subject-allocations', [SecondaryAdminController::class, 'allocateSubjectTeacher'])->name('subject-allocations.store');
            Route::post('/subject-allocations/{assignment}/end', [SecondaryAdminController::class, 'endSubjectAllocation'])->name('subject-allocations.end');
            Route::post('/teachers/{teacher}/eligibility', [SecondaryAdminController::class, 'teacherEligibility'])->name('teachers.eligibility');
            Route::post('/teachers/{teacher}/status', [SecondaryAdminController::class, 'teacherStatus'])->name('teachers.status');
            Route::post('/transitions/{transition}/decide', [SecondaryAdminController::class, 'decideTransition'])->name('transitions.decide');
            Route::post('/settings', [SecondaryAdminController::class, 'updateSettings'])->name('settings.update');
            Route::get('/report', [SecondaryAdminController::class, 'report'])->name('report');
            // Phase 2 E: assessment components, result lifecycle review,
            // report-card class generation and PIN status/actions.
            Route::post('/assessment-components/defaults', [SecondaryAdminController::class, 'assessmentDefaults'])->name('assessment-components.defaults');
            Route::post('/assessment-components', [SecondaryAdminController::class, 'storeComponent'])->name('assessment-components.store');
            Route::delete('/assessment-components/{component}', [SecondaryAdminController::class, 'destroyComponent'])->name('assessment-components.destroy');
            Route::post('/submissions/{submission}/under-review', [SecondaryAdminController::class, 'submissionUnderReview'])->name('submissions.under-review');
            Route::post('/submissions/{submission}/approve', [SecondaryAdminController::class, 'submissionApprove'])->name('submissions.approve');
            Route::post('/submissions/{submission}/return', [SecondaryAdminController::class, 'submissionReturn'])->name('submissions.return');
            Route::post('/submissions/{submission}/publish', [SecondaryAdminController::class, 'submissionPublish'])->name('submissions.publish');
            Route::post('/submissions/{submission}/lock', [SecondaryAdminController::class, 'submissionLock'])->name('submissions.lock');
            Route::post('/submissions/{submission}/reopen', [SecondaryAdminController::class, 'submissionReopen'])->name('submissions.reopen');
            Route::post('/report-cards/generate-class', [SecondaryAdminController::class, 'generateClassReportCards'])->name('report-cards.generate-class');
            Route::post('/pins/generate', [SecondaryAdminController::class, 'generatePins'])->name('pins.generate');
            Route::post('/pins/{pin}/revoke', [SecondaryAdminController::class, 'revokePin'])->name('pins.revoke');
            Route::post('/pins/{pin}/regenerate', [SecondaryAdminController::class, 'regeneratePin'])->name('pins.regenerate');
            // Phase 3 F: progression preview → batch confirm + history.
            Route::get('/classes/{class}/progression-preview', [SecondaryAdminController::class, 'progressionPreview'])->name('progression.preview');
            Route::post('/classes/{class}/progression', [SecondaryAdminController::class, 'applyProgression'])->name('progression.apply');
            Route::get('/progression-history', [SecondaryAdminController::class, 'progressionHistory'])->name('progression.history');
            // Phase 3 G: audience-scoped announcements (admin/teachers/students).
            Route::post('/announcements', [SecondaryAdminController::class, 'storeAnnouncement'])->name('announcements.store');
            Route::put('/announcements/{announcement}', [SecondaryAdminController::class, 'updateAnnouncement'])->name('announcements.update');
            Route::delete('/announcements/{announcement}', [SecondaryAdminController::class, 'destroyAnnouncement'])->name('announcements.destroy');
        });

        Route::prefix('nursery-framework')->name('nursery-framework.')->group(function () {
            Route::get('/', [NurseryFrameworkController::class, 'index'])->name('index');
            Route::post('/areas', [NurseryFrameworkController::class, 'storeArea'])->name('areas.store');
            Route::put('/areas/{area}', [NurseryFrameworkController::class, 'updateArea'])->name('areas.update');
            Route::post('/milestones', [NurseryFrameworkController::class, 'storeMilestone'])->name('milestones.store');
            Route::put('/milestones/{milestone}', [NurseryFrameworkController::class, 'updateMilestone'])->name('milestones.update');
            Route::delete('/milestones/{milestone}', [NurseryFrameworkController::class, 'destroyMilestone'])->name('milestones.destroy');
            Route::post('/term-summaries/{summary}/review', [NurseryFrameworkController::class, 'reviewSummary'])->name('term-summaries.review');
            Route::post('/term-summaries/{summary}/publish', [NurseryFrameworkController::class, 'publishSummary'])->name('term-summaries.publish');
            Route::post('/term-summaries/{summary}/return', [NurseryFrameworkController::class, 'returnSummary'])->name('term-summaries.return');
        });

        // Secondary timetable: weekly grid per class/teacher + entry
        // CRUD. Secondary module only (controller 404s for Nursery/
        // Primary administrators; LevelScoped binding hides entries).
        Route::prefix('timetable')->name('timetable.')->group(function () {
            Route::get('/', [TimetableController::class, 'index'])->name('index');
            Route::post('/', [TimetableController::class, 'store'])->name('store');
            Route::put('/{entry}', [TimetableController::class, 'update'])->name('update');
            Route::delete('/{entry}', [TimetableController::class, 'destroy'])->name('destroy');
        });

        // Academic calendar: shared term dates with optional level overrides
        Route::get('/calendar', [AcademicCalendarController::class, 'index'])->name('calendar.index');
        Route::put('/calendar/terms/{term}', [AcademicCalendarController::class, 'updateSharedTerm'])->name('calendar.terms.update');
        Route::put('/calendar/{term}/{schoolLevel}', [AcademicCalendarController::class, 'update'])->name('calendar.update');

        // Settings (Module 13)
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/',  [SettingsController::class, 'index'])->name('index');
            Route::put('/',  [SettingsController::class, 'update'])->name('update');
        });

        // Fees, payments, and expenses
        Route::prefix('fees')->name('fees.')->group(function () {
            Route::get('/categories',            [FeeController::class, 'categoriesIndex'])->name('categories');
            Route::post('/categories',           [FeeController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{category}', [FeeController::class, 'updateCategory'])->name('categories.update');

            Route::get('/structures',  [FeeController::class, 'structuresIndex'])->name('structures');
            Route::post('/structures', [FeeController::class, 'storeStructure'])->name('structures.store');

            Route::get('/invoices',                    [FeeController::class, 'invoicesIndex'])->name('invoices');
            Route::get('/invoices/{invoice}',           [FeeController::class, 'showInvoice'])->name('invoices.show');
            Route::post('/invoices',                    [FeeController::class, 'issueInvoice'])->name('invoices.store');
            Route::post('/invoices/issue-for-class',    [FeeController::class, 'issueClassInvoices'])->name('invoices.issue-for-class');
            Route::post('/invoices/{invoice}/waiver',   [FeeController::class, 'applyWaiver'])->name('invoices.waiver');
            Route::post('/invoices/remind-bulk',        [FeeController::class, 'remindBulk'])->middleware('throttle:5,1')->name('invoices.remind-bulk');
            Route::post('/invoices/{invoice}/remind',   [FeeController::class, 'remindInvoice'])->middleware('throttle:30,1')->name('invoices.remind');

            Route::post('/payments',                  [FeeController::class, 'recordPayment'])->name('payments.store');
            Route::post('/payments/{payment}/void',   [FeeController::class, 'voidPayment'])->name('payments.void');

            Route::get('/students/{student}/ledger', [FeeController::class, 'studentLedger'])->name('student-ledger');
            Route::get('/summary',                   [FeeController::class, 'summary'])->name('summary');

            Route::get('/expenses',                   [FeeController::class, 'expensesIndex'])->name('expenses');
            Route::post('/expenses',                  [FeeController::class, 'storeExpense'])->name('expenses.store');
            Route::post('/expenses/{expense}/decide',  [FeeController::class, 'decideExpense'])->name('expenses.decide');
        });

        // Documents
        Route::prefix('documents')->name('documents.')->group(function () {
            Route::get('/',             [DocumentController::class, 'index'])->name('index');
            Route::post('/',            [DocumentController::class, 'store'])->name('store');
            Route::get('/{document}/download', [DocumentController::class, 'download'])->name('download');
            Route::delete('/{document}', [DocumentController::class, 'destroy'])->name('destroy');
        });

        // Public website content + API key management (mandate Sections
        // 12-14) — a different trust boundary from the provider
        // integration below.
        Route::prefix('website')->name('website.')->group(function () {
            Route::get('/',                 [WebsiteSettingsController::class, 'index'])->name('index');
            Route::put('/',                 [WebsiteSettingsController::class, 'update'])->name('update');
            Route::post('/api-keys',        [WebsiteSettingsController::class, 'storeApiKey'])->name('api-keys.store');
            Route::delete('/api-keys/{key}', [WebsiteSettingsController::class, 'revokeApiKey'])->name('api-keys.revoke');
        });

        // Data export (mandate Section 25) — available unconditionally to
        // the school's own admin, including while suspended.
        Route::prefix('data-export')->name('data-export.')->group(function () {
            Route::get('/',                 [DataExportController::class, 'index'])->name('index');
            Route::post('/',                [DataExportController::class, 'store'])->middleware('throttle:5,1')->name('store');
            Route::get('/{filename}/download', [DataExportController::class, 'download'])->name('download');
        });

        // Provider integration boundary (Nexora Control Center management)
        // — this is the SCHOOL side of the boundary: an admin here controls
        // what a provider credential can do. See routes/provider.php for
        // the separate, differently-authenticated PROVIDER side.
        Route::prefix('provider')->name('provider.')->group(function () {
            Route::get('/',           [ProviderSettingsController::class, 'index'])->name('index');
            Route::put('/toggle',     [ProviderSettingsController::class, 'toggle'])->name('toggle');
            Route::post('/credentials', [ProviderSettingsController::class, 'store'])->name('credentials.store');
            Route::delete('/credentials/{credential}', [ProviderSettingsController::class, 'revoke'])->name('credentials.revoke');
        });

        Route::prefix('admissions')->name('admissions.')->group(function () {
            Route::get('/', [AdmissionController::class, 'index'])->name('index');
            Route::get('/create', [AdmissionController::class, 'create'])->name('create');
            Route::post('/', [AdmissionController::class, 'store'])->name('store');
            Route::get('/{admission}', [AdmissionController::class, 'show'])->name('show');
            Route::post('/{admission}/review', [AdmissionController::class, 'startReview'])->name('review');
            Route::post('/{admission}/decide', [AdmissionController::class, 'decide'])->name('decide');
            Route::post('/{admission}/withdraw', [AdmissionController::class, 'withdraw'])->name('withdraw');
        });

        Route::prefix('transfers')->name('transfers.')->group(function () {
            Route::get('/', [TransferController::class, 'index'])->name('index');
            Route::post('/incoming', [TransferController::class, 'incoming'])->name('incoming');
            Route::post('/outgoing', [TransferController::class, 'outgoing'])->name('outgoing');
        });

        // Students
        Route::prefix('students')->name('students.')->group(function () {
            Route::get('/', [StudentController::class, 'index'])->name('index');
            Route::get('/create', [StudentController::class, 'create'])->name('create');
            Route::post('/', [StudentController::class, 'store'])->name('store');
            Route::get('/{student}', [StudentController::class, 'show'])->name('show');
            Route::get('/{student}/edit', [StudentController::class, 'edit'])->name('edit');
            Route::put('/{student}', [StudentController::class, 'update'])->name('update');
            Route::delete('/{student}', [StudentController::class, 'destroy'])->name('destroy');
            Route::post('/{student}/archive', [StudentController::class, 'archive'])->name('archive');
            Route::post('/{id}/restore', [StudentController::class, 'restore'])->name('restore');
        });

        // Teachers
        Route::prefix('teachers')->name('teachers.')->group(function () {
            Route::get('/',                                    [TeacherController::class, 'index'])->name('index');
            Route::get('/create',                              [TeacherController::class, 'create'])->name('create');
            Route::post('/',                                   [TeacherController::class, 'store'])->name('store');
            Route::get('/{teacher}',                           [TeacherController::class, 'show'])->name('show');
            Route::get('/{teacher}/edit',                      [TeacherController::class, 'edit'])->name('edit');
            Route::get('/{teacher}/eligibility', [\App\Http\Controllers\Admin\TeacherEligibilityController::class, 'edit'])->name('eligibility.edit');
            Route::put('/{teacher}/eligibility', [\App\Http\Controllers\Admin\TeacherEligibilityController::class, 'update'])->name('eligibility.update');
            Route::put('/{teacher}',                           [TeacherController::class, 'update'])->name('update');
            Route::delete('/{teacher}',                        [TeacherController::class, 'destroy'])->name('destroy');
            Route::post('/{id}/restore',                       [TeacherController::class, 'restore'])->name('restore');
            Route::post('/{teacher}/assign-class',             [TeacherController::class, 'assignClass'])->name('assign-class');
            Route::delete('/{teacher}/classes/{class}',        [TeacherController::class, 'removeFromClass'])->name('remove-class');
        });

        // Classes
        Route::prefix('classes')->name('classes.')->group(function () {
            Route::get('/',                        [ClassController::class, 'index'])->name('index');
            Route::get('/create',                  [ClassController::class, 'create'])->name('create');
            Route::post('/',                       [ClassController::class, 'store'])->name('store');
            Route::get('/{class}',                 [ClassController::class, 'show'])->name('show');
            Route::get('/{class}/edit',            [ClassController::class, 'edit'])->name('edit');
            Route::put('/{class}',                 [ClassController::class, 'update'])->name('update');
            Route::delete('/{class}',              [ClassController::class, 'destroy'])->name('destroy');
            Route::post('/{class}/toggle-active',  [ClassController::class, 'toggleActive'])->name('toggle-active');
            // Streams (nested under classes)
            Route::post('/streams',                [ClassController::class, 'storeStream'])->name('streams.store');
            Route::put('/streams/{stream}',        [ClassController::class, 'updateStream'])->name('streams.update');
            Route::delete('/streams/{stream}',     [ClassController::class, 'destroyStream'])->name('streams.destroy');
        });

        // Subjects
        Route::prefix('subjects')->name('subjects.')->group(function () {
            Route::get('/',                                              [SubjectController::class, 'index'])->name('index');
            Route::get('/create',                                        [SubjectController::class, 'create'])->name('create');
            Route::post('/',                                             [SubjectController::class, 'store'])->name('store');
            Route::get('/{subject}',                                     [SubjectController::class, 'show'])->name('show');
            Route::get('/{subject}/edit',                                [SubjectController::class, 'edit'])->name('edit');
            Route::put('/{subject}',                                     [SubjectController::class, 'update'])->name('update');
            Route::delete('/{subject}',                                  [SubjectController::class, 'destroy'])->name('destroy');
            // Class assignments
            Route::post('/assign-class',                                 [SubjectController::class, 'assignToClass'])->name('assign-class');
            Route::delete('/{subject}/classes/{classId}',                [SubjectController::class, 'removeFromClass'])->name('remove-class');
            // Teacher allocations
            Route::post('/teachers/{teacher}/assign',                    [SubjectController::class, 'assignToTeacher'])->name('assign-teacher');
            Route::delete('/teachers/{teacher}/{subject}/classes/{classId}', [SubjectController::class, 'removeFromTeacher'])->name('remove-teacher');
        });

        // Attendance
        Route::prefix('attendance')->name('attendance.')->group(function () {
            Route::get('/',                                     [AttendanceController::class, 'index'])->name('index');
            Route::post('/',                                    [AttendanceController::class, 'store'])->name('store');
            Route::put('/{attendance}',                         [AttendanceController::class, 'update'])->name('update');
            Route::get('/reports/class',                        [AttendanceController::class, 'classReport'])->name('class-report');
            Route::get('/reports/student/{studentId}',          [AttendanceController::class, 'studentReport'])->name('student-report');
        });

        // Results
        Route::prefix('results')->name('results.')->group(function () {
            Route::get('/',                                   [ResultController::class, 'index'])->name('index');
            Route::get('/sessions/create',                    [ResultController::class, 'createSession'])->name('session.create');
            Route::post('/sessions',                          [ResultController::class, 'storeSession'])->name('session.store');
            Route::get('/sessions/{session}',                 [ResultController::class, 'showSession'])->name('session');
            Route::delete('/sessions/{session}',              [ResultController::class, 'destroySession'])->name('session.destroy');
            Route::post('/sessions/{session}/publish',        [ResultController::class, 'publishSession'])->name('session.publish');
            Route::post('/sessions/{session}/unpublish',      [ResultController::class, 'unpublishSession'])->name('session.unpublish');
            Route::get('/sessions/{session}/entry',           [ResultController::class, 'entrySheet'])->name('entry');
            Route::post('/save',                              [ResultController::class, 'saveResults'])->name('save');
            Route::get('/sessions/{session}/report',          [ResultController::class, 'sessionReport'])->name('report');
            Route::get('/transcript/{student}',               [ResultController::class, 'studentTranscript'])->name('transcript');
        });

        // Promotions
        Route::prefix('promotions')->name('promotions.')->group(function () {
            Route::get('/',                         [PromotionController::class, 'index'])->name('index');
            Route::post('/bulk',                    [PromotionController::class, 'bulk'])->name('bulk');
            Route::post('/student/{student}',       [PromotionController::class, 'single'])->name('single');
            Route::get('/history',                  [PromotionController::class, 'history'])->name('history');
        });

        // CMS
        Route::prefix('cms')->name('cms.')->group(function () {
            Route::get('/announcements',                          [CmsController::class, 'announcements'])->name('announcements');
            Route::post('/announcements',                         [CmsController::class, 'storeAnnouncement'])->name('announcements.store');
            Route::put('/announcements/{announcement}',           [CmsController::class, 'updateAnnouncement'])->name('announcements.update');
            Route::delete('/announcements/{announcement}',        [CmsController::class, 'destroyAnnouncement'])->name('announcements.destroy');
            Route::post('/announcements/{announcement}/archive',  [CmsController::class, 'archiveAnnouncement'])->name('announcements.archive');
            Route::get('/announcements/{announcement}/attachment', [CmsController::class, 'downloadAttachment'])->name('announcements.attachment');
            Route::get('/school-info',                            [CmsController::class, 'schoolInfo'])->name('school-info');
            Route::put('/school-info',                            [CmsController::class, 'updateSchoolInfo'])->name('school-info.update');
        });

        // PIN Management
        Route::prefix('pins')->name('pins.')->group(function () {
            Route::get('/',                                  [PinController::class, 'index'])->name('index');
            Route::post('/generate',                         [PinController::class, 'generate'])->name('generate');
            Route::get('/sessions/{session}',                [PinController::class, 'showSession'])->name('session');
            Route::post('/{pin}/revoke',                     [PinController::class, 'revoke'])->name('revoke');
            Route::post('/{pin}/replace',                    [PinController::class, 'replace'])->name('replace');
            Route::post('/sessions/{session}/revoke-all',    [PinController::class, 'revokeAll'])->name('revoke-all');
        });

        // Report Cards (protected subsystem — constitution Rule 8)
        Route::prefix('report-cards')->name('report-cards.')->group(function () {
            Route::get('/',                                      [ReportCardController::class, 'index'])->name('index');
            Route::post('/generate-bulk',                        [ReportCardController::class, 'generateBulk'])->name('generate-bulk');
            Route::get('/{reportCard}',                          [ReportCardController::class, 'show'])->name('show');
            Route::get('/{reportCard}/preview',                  [ReportCardController::class, 'preview'])->name('preview');
            Route::post('/{reportCard}/generate',                [ReportCardController::class, 'generate'])->name('generate');
            Route::post('/{reportCard}/lock',                    [ReportCardController::class, 'lock'])->name('lock');
            Route::post('/{reportCard}/unlock',                  [ReportCardController::class, 'unlock'])->name('unlock');
            Route::post('/{reportCard}/publish',                 [ReportCardController::class, 'publish'])->name('publish');
            Route::post('/{reportCard}/revoke',                  [ReportCardController::class, 'revoke'])->name('revoke');
            Route::post('/bulk-lock',                            [ReportCardController::class, 'bulkLock'])->name('bulk-lock');
            Route::post('/bulk-publish',                         [ReportCardController::class, 'bulkPublish'])->name('bulk-publish');
        });

        // Report Card Studio + Reporting Management Centre (Stage 2).
        Route::prefix('report-studio')->name('report-studio.')->group(function () {
            Route::get('/', [ReportStudioController::class, 'index'])->name('index');
            Route::get('/centre', [ReportStudioController::class, 'centre'])->name('centre');
            Route::get('/preview', [ReportStudioController::class, 'preview'])->name('preview');
            Route::post('/preview', [ReportStudioController::class, 'preview'])->name('preview.post');
            Route::post('/templates/{template}/personalize', [ReportStudioController::class, 'personalize'])->name('templates.personalize');
            Route::post('/templates/{template}/design', [ReportStudioController::class, 'saveDesign'])->name('templates.design');
            Route::post('/templates/{template}/activate', [ReportStudioController::class, 'activate'])->name('templates.activate');
            Route::post('/templates/{template}/duplicate', [ReportStudioController::class, 'duplicate'])->name('templates.duplicate');
            Route::post('/templates/{template}/restore', [ReportStudioController::class, 'restore'])->name('templates.restore');
            Route::post('/templates/{template}/archive', [ReportStudioController::class, 'archive'])->name('templates.archive');
            Route::get('/templates/{template}/versions', [ReportStudioController::class, 'versions'])->name('templates.versions');
            Route::post('/generate-class', [ReportStudioController::class, 'generateClass'])->name('generate-class');
            Route::get('/export/zip', [ReportStudioController::class, 'zip'])->name('export.zip');
            Route::get('/export/combined-pdf', [ReportStudioController::class, 'combinedPdf'])->name('export.combined-pdf');
            Route::post('/report-cards/{reportCard}/correct', [ReportStudioController::class, 'correct'])->name('report-cards.correct');
            Route::post('/photo-requests/{photoRequest}/decide', [ReportStudioController::class, 'decidePhoto'])->name('photo-requests.decide');
        });
    });

/*
|--------------------------------------------------------------------------
| Report Card Download (signed URL — no auth required, token-gated)
|--------------------------------------------------------------------------
*/
Route::get('/report-cards/{reportCard}/download', [ReportCardController::class, 'download'])->middleware('throttle:30,1')
    ->name('report-cards.download');

/*
|--------------------------------------------------------------------------
| Teacher Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', ForcePasswordChange::class, RequireRole::class . ':teacher', EnsureLevelModule::class, EnforceServiceStatus::class])
    ->prefix('teacher')
    ->name('teacher.')
    ->group(function () {
        Route::get('/dashboard', [TeacherDashboardController::class, 'index'])->name('dashboard');

        // Own weekly timetable (Secondary teachers only; 404 otherwise).
        Route::get('/timetable', [TeacherTimetableController::class, 'index'])->name('timetable.index');

        // Nursery developmental observations: Nursery-module class teachers
        // only (EnsureLevelModule + LevelScoped + controller checks).
        Route::get('/nursery-observations', [NurseryObservationController::class, 'index'])->name('nursery-observations.index');
        Route::post('/nursery-observations', [NurseryObservationController::class, 'store'])->name('nursery-observations.store');
        Route::put('/nursery-observations/{observation}', [NurseryObservationController::class, 'update'])->name('nursery-observations.update');
        Route::post('/nursery-observations/{observation}/publish', [NurseryObservationController::class, 'publish'])->name('nursery-observations.publish');
        // Milestone progress marking + term-summary compilation (same
        // Nursery class-teacher scope as observations).
        Route::post('/nursery-milestone-progress', [NurseryObservationController::class, 'storeProgress'])->name('nursery-milestone-progress.store');
        Route::post('/nursery-term-summaries', [NurseryObservationController::class, 'compileSummary'])->name('nursery-term-summaries.store');

        // Attendance — class teachers only, per class (TeacherAccessService).
        Route::prefix('attendance')->name('attendance.')->group(function () {
            Route::get('/',              [TeacherAttendanceController::class, 'index'])->name('index');
            Route::post('/',             [TeacherAttendanceController::class, 'store'])->name('store');
            Route::put('/{attendance}',  [TeacherAttendanceController::class, 'update'])->name('update');
        });

        // Result entry — Primary: class teacher of the stream, all configured
        // subjects. Secondary/Nursery: subject assignment. (TeacherAccessService.)
        Route::prefix('results')->name('results.')->group(function () {
            Route::get('/',                          [TeacherResultEntryController::class, 'index'])->name('index');
            Route::get('/sessions/{session}/entry',  [TeacherResultEntryController::class, 'entrySheet'])->name('entry');
            Route::post('/save',                     [TeacherResultEntryController::class, 'save'])->name('save');
        });
        Route::post('/results/submit', [TeacherResultEntryController::class, 'submit'])->name('results.submit');

        // Nursery class-teacher workspace (Phase B): My Class, lessons,
        // curriculum coverage, activities, pupil profiles, profile.
        Route::prefix('nursery')->name('nursery.')->group(function () {
            Route::get('/', [NurseryWorkspaceController::class, 'index'])->name('index');
            Route::get('/pupils/{student}', [NurseryWorkspaceController::class, 'pupilProfile'])->name('pupils.show');
            Route::post('/pupils/{student}/correction-requests', [NurseryWorkspaceController::class, 'storeCorrectionRequest'])->name('pupils.correction-requests.store');
            Route::post('/lessons', [NurseryWorkspaceController::class, 'storeLesson'])->name('lessons.store');
            Route::put('/lessons/{lesson}', [NurseryWorkspaceController::class, 'updateLesson'])->name('lessons.update');
            Route::delete('/lessons/{lesson}', [NurseryWorkspaceController::class, 'destroyLesson'])->name('lessons.destroy');
            Route::post('/curriculum-progress', [NurseryWorkspaceController::class, 'storeCurriculumProgress'])->name('curriculum-progress.store');
            Route::post('/activities', [NurseryWorkspaceController::class, 'storeActivity'])->name('activities.store');
            Route::delete('/activities/{activity}', [NurseryWorkspaceController::class, 'destroyActivity'])->name('activities.destroy');
            Route::get('/activities/{activity}/attachment', [NurseryWorkspaceController::class, 'downloadActivityAttachment'])->name('activities.attachment');
            Route::put('/profile', [NurseryWorkspaceController::class, 'updateProfile'])->name('profile.update');
            Route::post('/profile/password', [NurseryWorkspaceController::class, 'updatePassword'])->name('profile.password');
            Route::put('/profile/recovery', [NurseryWorkspaceController::class, 'updateRecovery'])->name('profile.recovery');
        });
        // Primary class-teacher workspace (Phase B): one class teacher
        // per stream, all configured subjects auto-available.
        Route::prefix('primary')->name('primary.')->group(function () {
            Route::get('/', [PrimaryWorkspaceController::class, 'index'])->name('index');
            Route::get('/pupils/{student}', [PrimaryWorkspaceController::class, 'pupilProfile'])->name('pupils.show');
            Route::post('/pupils/{student}/correction-requests', [PrimaryWorkspaceController::class, 'storeCorrectionRequest'])->name('pupils.correction-requests.store');
            Route::post('/lessons', [PrimaryWorkspaceController::class, 'storeLesson'])->name('lessons.store');
            Route::put('/lessons/{lesson}', [PrimaryWorkspaceController::class, 'updateLesson'])->name('lessons.update');
            Route::delete('/lessons/{lesson}', [PrimaryWorkspaceController::class, 'destroyLesson'])->name('lessons.destroy');
            Route::post('/curriculum-progress', [PrimaryWorkspaceController::class, 'storeCurriculumProgress'])->name('curriculum-progress.store');
            Route::post('/activities', [PrimaryWorkspaceController::class, 'storeActivity'])->name('activities.store');
            Route::delete('/activities/{activity}', [PrimaryWorkspaceController::class, 'destroyActivity'])->name('activities.destroy');
            Route::get('/activities/{activity}/attachment', [PrimaryWorkspaceController::class, 'downloadActivityAttachment'])->name('activities.attachment');
            Route::post('/timetable', [PrimaryWorkspaceController::class, 'storeTimetable'])->name('timetable.store');
            Route::delete('/timetable/{entry}', [PrimaryWorkspaceController::class, 'destroyTimetable'])->name('timetable.destroy');
            Route::post('/report-prep/pupil', [PrimaryWorkspaceController::class, 'savePupilReportPrep'])->name('report-prep.pupil');
            Route::put('/profile', [PrimaryWorkspaceController::class, 'updateProfile'])->name('profile.update');
            Route::post('/profile/password', [PrimaryWorkspaceController::class, 'updatePassword'])->name('profile.password');
            Route::put('/profile/recovery', [PrimaryWorkspaceController::class, 'updateRecovery'])->name('profile.recovery');
        });
        // Secondary workspace (Phase 2 D): subject-teacher scope and
        // class-teacher scope are distinct; neither lends the other
        // authority. Secondary teachers only (controller 404s otherwise).
        Route::prefix('secondary')->name('secondary.')->group(function () {
            Route::get('/', [SecondaryWorkspaceController::class, 'index'])->name('index');
            Route::get('/students/{student}', [SecondaryWorkspaceController::class, 'studentProfile'])->name('students.show');
            Route::post('/lessons', [SecondaryWorkspaceController::class, 'storeLesson'])->name('lessons.store');
            Route::put('/lessons/{lesson}', [SecondaryWorkspaceController::class, 'updateLesson'])->name('lessons.update');
            Route::delete('/lessons/{lesson}', [SecondaryWorkspaceController::class, 'destroyLesson'])->name('lessons.destroy');
            Route::post('/curriculum-progress', [SecondaryWorkspaceController::class, 'storeCurriculumProgress'])->name('curriculum-progress.store');
            Route::post('/period-attendance', [SecondaryWorkspaceController::class, 'storePeriodAttendance'])->name('period-attendance.store');
            Route::post('/remarks', [SecondaryWorkspaceController::class, 'saveRemarks'])->name('remarks.store');
        });
        Route::get('/report-cards', [TeacherOpsController::class, 'reportCards'])->name('report-cards.index');
        Route::post('/report-cards/draft', [TeacherOpsController::class, 'savePreparation'])->name('report-cards.draft');
        Route::post('/report-cards/submit', [TeacherOpsController::class, 'submitPreparation'])->name('report-cards.submit');
        Route::post('/issues', [TeacherOpsController::class, 'storeIssue'])->name('issues.store');
        Route::post('/attendance/{attendance}/correction', [TeacherOpsController::class, 'storeCorrection'])->name('attendance.correction');
        // Class Reporting Workspace (Stage 1): completeness, general
        // remarks, behavioural/psychomotor, class submission pipeline.
        Route::prefix('reporting')->name('reporting.')->group(function () {
            Route::get('/', [TeacherReportingController::class, 'index'])->name('index');
            Route::post('/general-remarks', [TeacherReportingController::class, 'saveGeneralRemarks'])->name('general-remarks');
            Route::post('/behaviour-ratings', [TeacherReportingController::class, 'saveBehaviourRatings'])->name('behaviour-ratings');
            Route::post('/subject-remarks', [TeacherReportingController::class, 'saveSubjectRemarks'])->name('subject-remarks');
            Route::post('/transition', [TeacherReportingController::class, 'transition'])->name('transition');
        });
    });

/*
|--------------------------------------------------------------------------
| Level Admin Workspace
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', ForcePasswordChange::class, RequireRole::class . ':level_admin', EnsureLevelModule::class, EnforceServiceStatus::class])
    ->prefix('level-admin')
    ->name('level-admin.')
    ->group(function () {
        Route::get('/dashboard', [LevelAdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/setup', [LevelAdminSetupController::class, 'index'])->name('setup');
        Route::post('/setup/steps/{step}/skip', [LevelAdminSetupController::class, 'skipStep'])->name('setup.steps.skip');
        Route::delete('/setup/steps/{step}/skip', [LevelAdminSetupController::class, 'unskipStep'])->name('setup.steps.unskip');
        Route::post('/setup/dismiss-prompt', [LevelAdminSetupController::class, 'dismissPrompt'])->name('setup.dismiss-prompt');
        Route::get('/ops', [OpsReviewController::class, 'index'])->name('ops.index');
        Route::post('/ops/corrections/{correction}/decide', [OpsReviewController::class, 'decideCorrection'])->name('ops.corrections.decide');
        Route::post('/ops/issues/{issue}/decide', [OpsReviewController::class, 'decideIssue'])->name('ops.issues.decide');
        Route::post('/ops/submissions/{submission}/return', [OpsReviewController::class, 'returnSubmission'])->name('ops.submissions.return');
        Route::post('/ops/submissions/{submission}/approve', [OpsReviewController::class, 'approveSubmission'])->name('ops.submissions.approve');
        Route::post('/ops/submissions/{submission}/under-review', [OpsReviewController::class, 'startReviewSubmission'])->name('ops.submissions.under-review');
        Route::post('/ops/submissions/{submission}/publish', [OpsReviewController::class, 'publishSubmission'])->name('ops.submissions.publish');
        Route::post('/ops/submissions/{submission}/lock', [OpsReviewController::class, 'lockSubmission'])->name('ops.submissions.lock');
        Route::post('/ops/submissions/{submission}/reopen', [OpsReviewController::class, 'reopenSubmission'])->name('ops.submissions.reopen');
        Route::post('/ops/preparations/{preparation}/return', [OpsReviewController::class, 'returnPreparation'])->name('ops.preparations.return');
        Route::post('/ops/preparations/{preparation}/approve', [OpsReviewController::class, 'approvePreparation'])->name('ops.preparations.approve');
        Route::post('/ops/pipeline/{preparation}/transition', [OpsReviewController::class, 'transitionPipeline'])->name('ops.pipeline.transition');
        Route::post('/ops/pipeline/bulk', [OpsReviewController::class, 'bulkPipeline'])->name('ops.pipeline.bulk');
        Route::post('/ops/reporting-config', [OpsReviewController::class, 'saveReportingConfig'])->name('ops.reporting-config');
        Route::get('/students', [LevelAdminStudentController::class, 'index'])->name('students.index');
        Route::put('/students/{student}/class', [LevelAdminStudentController::class, 'assignClass'])->name('students.assign-class');
        Route::post('/students/{student}/portal-account', [LevelAdminStudentController::class, 'issuePortalAccount'])->name('students.portal-account');
        Route::get('/calendar', [LevelAdminCalendarController::class, 'index'])->name('calendar.index');
        Route::get('/teachers/assignments', [LevelAdminTeacherAssignmentController::class, 'index'])->name('teachers.assignments');
        Route::post('/teachers/class-teacher', [LevelAdminTeacherAssignmentController::class, 'assignClassTeacher'])->name('teachers.class-teacher');
        Route::post('/teachers/subject', [LevelAdminTeacherAssignmentController::class, 'assignSubjectTeacher'])->name('teachers.subject');
        Route::delete('/teachers/assignments/{assignmentId}', [LevelAdminTeacherAssignmentController::class, 'endAssignment'])->whereNumber('assignmentId')->name('teachers.assignments.end');
        Route::post('/fees/remind-bulk', [LevelAdminFeeReminderController::class, 'remindBulk'])->middleware('throttle:5,1')->name('fees.remind-bulk');

    });

/*
|--------------------------------------------------------------------------
| Student Portal Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', ForcePasswordChange::class, RequireRole::class . ':student', EnsureLevelModule::class, EnforceServiceStatus::class])
    ->prefix('portal')
    ->name('student.')
    ->group(function () {
        Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');
        // Own class timetable (Secondary students only; 404 otherwise).
        Route::get('/timetable', [StudentTimetableController::class, 'index'])->name('timetable.index');
        // Own stream homework attachment (Primary/Nursery activities).
        Route::get('/activities/{activity}/attachment', [StudentDashboardController::class, 'activityAttachment'])->name('activities.attachment');
        // Own report history (current + historical) and photo update.
        Route::get('/reports', [StudentReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/{reportCard}', [StudentReportsController::class, 'show'])->name('reports.show');
        Route::get('/reports/{reportCard}/pdf', [StudentReportsController::class, 'pdf'])->name('reports.pdf');
        Route::post('/reports/photo', [StudentReportsController::class, 'submitPhoto'])->name('reports.photo');
    });

// No parent portal routes: guardians remain student contact records only.

/*
|--------------------------------------------------------------------------
| Public School Website (mandate Sections 12-14)
|--------------------------------------------------------------------------
|
| The school's own public-facing homepage — not the Nexora marketing
| site, and not a login screen. No authentication; content comes from
| SettingsService::websiteContent() and published, public-audience
| announcements. If a school has disabled its public website, this 404s
| rather than silently showing a blank or broken page.
|
*/
Route::get('/', [PublicWebsiteController::class, 'index'])->name('public.website');

/*
|--------------------------------------------------------------------------
| Public Portal — PIN-gated report card access (no auth required)
|--------------------------------------------------------------------------
*/
Route::prefix('portal')->name('portal.')->group(function () {
    Route::get('/pin',                                  [PortalController::class, 'pinEntry'])->name('pin-entry');
    Route::post('/pin/verify',                          [PortalController::class, 'verifyPin'])->name('pin-verify');
    Route::get('/report-card/{reportCard}',             [PortalController::class, 'viewReportCard'])->name('report-card.view');
});

// Profile/school images (authorized serving; see routes/images.php)
require __DIR__.'/images.php';
