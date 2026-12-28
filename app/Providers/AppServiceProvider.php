<?php

namespace App\Providers;

use App\Models\Attendance;
use App\Models\Document;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Policies\AttendancePolicy;
use App\Policies\DocumentPolicy;
use App\Policies\SchoolClassPolicy;
use App\Policies\StudentPolicy;
use App\Policies\SubjectPolicy;
use App\Policies\TeacherPolicy;
use App\Services\AcademicCalendarService;
use App\Services\AdmissionService;
use App\Services\TransferService;
use App\Services\AttendanceService;
use App\Services\AuthService;
use App\Services\ClassService;
use App\Services\CmsService;
use App\Services\DocumentService;
use App\Services\FeeService;
use App\Services\GradingService;
use App\Services\GuardianAccessService;
use App\Services\PinService;
use App\Services\Provider\HealthCheckService;
use App\Services\Provider\InstallationService;
use App\Services\Provider\MaintenanceService;
use App\Services\Provider\ProviderAuditService;
use App\Services\PromotionService;
use App\Services\ReportCard\ReportCardAuditService;
use App\Services\ReportCard\ReportCardCacheService;
use App\Services\ReportCard\ReportCardLockService;
use App\Services\ReportCard\ReportCardPdfService;
use App\Services\ReportCard\ReportCardRendererService;
use App\Services\ReportCard\ReportCardService;
use App\Services\ReportCard\ReportCardSnapshotService;
use App\Services\ReportCard\ReportCardStateMachine;
use App\Services\ResultService;
use App\Services\SettingsService;
use App\Services\SharedSettingsService;
use App\Services\StudentService;
use App\Services\SubjectService;
use App\Services\DashboardMetricsService;
use App\Services\TeacherAccessService;
use App\Services\TeacherOpsService;
use App\Services\TeacherService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Default notification channel binding: logs instead of sending.
        // Replace this binding with a real implementation (Termii, Africa's
        // Talking, etc.) once the school has chosen and configured an SMS/
        // WhatsApp provider — nothing that depends on NotificationChannel
        // or NotificationService needs to change when that happens.
        $this->app->bind(
            \App\Contracts\NotificationChannel::class,
            \App\Services\Notification\NullNotificationChannel::class,
        );
        $this->app->singleton(\App\Services\Notification\NotificationService::class);

        $this->app->singleton(AuthService::class);
        $this->app->singleton(StudentService::class);
        $this->app->singleton(AdmissionService::class);
        $this->app->singleton(TransferService::class);
        $this->app->singleton(TeacherService::class);
        $this->app->singleton(ClassService::class);
        $this->app->singleton(SubjectService::class);
        $this->app->singleton(AttendanceService::class);
        $this->app->singleton(GradingService::class);
        $this->app->singleton(ResultService::class);
        $this->app->singleton(PromotionService::class);
        $this->app->singleton(CmsService::class);
        $this->app->singleton(PinService::class);
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(SharedSettingsService::class);
        $this->app->singleton(AcademicCalendarService::class);

        // Object-level authorization services. Singleton matters here, not
        // just for consistency: each memoizes per-request via an
        // instance-level array (teacherFor()/guardianFor()) — without a
        // shared instance per request, that memoization silently would
        // not work, since the container would hand out a fresh,
        // empty-cache instance to every injection point.
        $this->app->singleton(TeacherAccessService::class);
        $this->app->singleton(TeacherOpsService::class);
        $this->app->singleton(DashboardMetricsService::class);
        $this->app->singleton(GuardianAccessService::class);

        $this->app->singleton(FeeService::class);
        $this->app->singleton(DocumentService::class);
        $this->app->singleton(\App\Services\DataExportService::class);

        // Provider integration boundary
        $this->app->singleton(InstallationService::class);
        $this->app->singleton(HealthCheckService::class);
        $this->app->singleton(ProviderAuditService::class);
        $this->app->singleton(MaintenanceService::class);

        // Report Card engine — protected subsystem (constitution Rule 8)
        $this->app->singleton(ReportCardStateMachine::class);
        $this->app->singleton(ReportCardAuditService::class);
        $this->app->singleton(ReportCardRendererService::class);
        $this->app->singleton(ReportCardSnapshotService::class);
        $this->app->singleton(ReportCardCacheService::class);
        $this->app->singleton(ReportCardLockService::class);
        $this->app->singleton(ReportCardPdfService::class);
        $this->app->singleton(ReportCardService::class);
    }

    public function boot(): void
    {
        Gate::policy(Student::class,     StudentPolicy::class);
        Gate::policy(Teacher::class,     TeacherPolicy::class);
        Gate::policy(SchoolClass::class, SchoolClassPolicy::class);
        Gate::policy(Subject::class,     SubjectPolicy::class);
        Gate::policy(Attendance::class,  AttendancePolicy::class);
        Gate::policy(Document::class,    DocumentPolicy::class);
    }
}
