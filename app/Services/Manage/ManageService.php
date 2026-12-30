<?php

namespace App\Services\Manage;

use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Models\ManageAuditLog;
use App\Models\SchoolLevel;
use App\Models\User;
use App\Services\LevelModuleService;
use App\Services\Provider\InstallationService;
use App\Support\LevelModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Owner-channel operations for the Nexora Control Center (see
 * docs/NEXORA-MANAGE-API.md for the contract and semantics).
 *
 * Boundaries: roster/health metadata and administrator/module lifecycle
 * only. This service never returns learner or teacher records.
 */
class ManageService
{
    public function __construct(
        private readonly LevelModuleService $modules,
        private readonly InstallationService $installations,
    ) {}

    /** Contract vocabulary <-> stored enum (grace == grace_period). */
    public static function contractStatus(ServiceStatus $status): string
    {
        return $status === ServiceStatus::GracePeriod ? 'grace' : $status->value;
    }

    public static function statusFromContract(string $value): ?ServiceStatus
    {
        return match ($value) {
            'active' => ServiceStatus::Active,
            'renewal_due' => ServiceStatus::RenewalDue,
            'grace', 'grace_period' => ServiceStatus::GracePeriod,
            'suspended' => ServiceStatus::Suspended,
            'archived' => ServiceStatus::Archived,
            default => null,
        };
    }

    public function health(): array
    {
        $levels = SchoolLevel::query()->get()->keyBy('code');
        $admins = $this->adminRoster();

        $modules = [];
        foreach (array_keys(LevelModule::CODES) as $code) {
            $level = $levels->get($code);
            $modules[] = [
                'level' => $code,
                'initialized' => (bool) $level?->isInitialized(),
                'admin_count' => collect($admins)->where('level', $code)->count(),
            ];
        }

        $installation = $this->installations->current();

        return [
            'app' => 'srms',
            'version' => (string) config('app.version', 'unreleased'),
            'installation_id' => $installation->installation_id,
            'modules' => $modules,
            'admins' => $admins,
            'service_status' => self::contractStatus($installation->service_status ?? ServiceStatus::Active),
            'entitlements' => $this->entitlements(),
        ];
    }

    /** Administrator roster only — never learner/teacher data. */
    public function adminRoster(): array
    {
        $levelCodes = SchoolLevel::query()->pluck('code', 'id');

        return User::query()
            ->whereIn('role', [UserRole::LevelAdmin, UserRole::Admin])
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'login_id' => $user->login_id,
                'level' => $user->school_level_id ? ($levelCodes[$user->school_level_id] ?? null) : null,
                'active' => (bool) $user->is_active,
                'bootstrap' => $user->isBootstrapAdministrator(),
            ])
            ->all();
    }

    public function entitlements(): array
    {
        $stored = $this->installations->current()->entitlements;

        return [
            'plan' => is_array($stored) ? ($stored['plan'] ?? null) : null,
            'features' => is_array($stored) && is_array($stored['features'] ?? null) ? $stored['features'] : [],
        ];
    }

    /**
     * Issue a bootstrap credential. The owner channel may force issuance
     * even when administrators already exist (operator recovery); a
     * duplicate email is still refused. Temporary password shown once.
     *
     * @return array{user: User, temp_password: string}
     */
    public function issueBootstrap(?string $email, ?string $name): array
    {
        $email = $email !== null && trim($email) !== ''
            ? Str::lower(trim($email))
            : 'bootstrap-'.Str::lower(Str::random(10)).'@nexora.invalid';
        $name = $name !== null && trim($name) !== '' ? trim($name) : 'Administrator';

        [$user, $tempPassword] = $this->modules->issueBootstrapAdministrator(
            name: $name,
            email: $email,
            force: true,
        );

        return ['user' => $user, 'temp_password' => $tempPassword];
    }

    /**
     * Return an administrator to bootstrap state: level unassigned,
     * sessions revoked, NEW temporary password (shown once) so the old
     * credential stops working immediately.
     *
     * @return array{user: User, temp_password: string}
     */
    public function resetAdminToBootstrap(User $user): array
    {
        $this->assertAdministrator($user);

        $tempPassword = DB::transaction(function () use ($user) {
            $password = $this->modules->resetToBootstrap($user, forcePasswordChange: true, resetPassword: true);
            $this->revokeSessions([$user->id]);

            return $password;
        });

        return ['user' => $user->refresh(), 'temp_password' => $tempPassword];
    }

    /**
     * Delete an administrator account. Safeguard: the last administrator
     * of an initialized module cannot be deleted this way (422) — use
     * module reset/delete, which is explicit about the whole module.
     *
     * Deletion is a scrubbed soft-delete: sessions revoked, password
     * randomised, email/login_id replaced with tombstones (freeing the
     * real identifiers for re-issue), account deactivated. Historical
     * records that reference the account (e.g. enrollment changes) keep
     * a valid, anonymous reference instead of breaking.
     */
    public function deleteAdmin(User $user): void
    {
        $this->assertAdministrator($user);

        if ($user->school_level_id !== null) {
            $level = SchoolLevel::find($user->school_level_id);
            $remaining = User::query()
                ->where('role', UserRole::LevelAdmin)
                ->where('school_level_id', $user->school_level_id)
                ->whereKeyNot($user->id)
                ->count();

            if ($level?->isInitialized() && $remaining === 0) {
                throw ValidationException::withMessages([
                    'admin' => "Cannot delete the last administrator of the initialized {$level->name} module. Reset or delete the module instead.",
                ]);
            }
        }

        DB::transaction(function () use ($user) {
            $this->revokeSessions([$user->id]);
            $this->scrubAndSoftDeleteUsers([$user->id]);
            if ($user->school_level_id !== null) {
                SchoolLevel::where('initialized_by', $user->id)->update(['initialized_by' => null]);
            }
        });
    }

    public function applyServiceStatus(ServiceStatus $status, ?string $note = null): void
    {
        $this->installations->setServiceStatus($status, $note);
    }

    public function setEntitlements(?string $plan, array $features): array
    {
        $this->installations->current()->forceFill([
            'entitlements' => ['plan' => $plan, 'features' => $features],
            'entitlements_updated_at' => now(),
        ])->save();

        return $this->entitlements();
    }

    /**
     * Module lifecycle semantics (documented contract):
     *
     *  RESET  — wipe the module's educational/financial data and
     *           uninitialize it; its administrators return to bootstrap
     *           state (level unassigned, forced password change,
     *           sessions revoked, password itself unchanged) and must
     *           choose a level again at next login.
     *  DELETE — same wipe + uninitialize, and the module's administrator
     *           accounts are deleted (scrubbed soft-delete) entirely.
     *
     * Both keep the school_levels row, leave other modules fully intact,
     * and never touch shared/legacy rows with a null school_level_id
     * (except rows that belong to the module through a parent record,
     * e.g. a learner in one of its classes). Audit logs are retained.
     * Learner/teacher/guardian login accounts of the module are deleted
     * (scrubbed) in both cases — their records are wiped with the module.
     *
     * @return array{level: string, mode: string, deleted: array<string,int>, admins_affected: int}
     */
    public function wipeModule(string $levelCode, string $mode): array
    {
        if (! LevelModule::isValidCode($levelCode)) {
            throw ValidationException::withMessages(['level' => 'Unknown module level.']);
        }

        return DB::transaction(function () use ($levelCode, $mode) {
            $level = SchoolLevel::query()->lockForUpdate()->where('code', $levelCode)->first();
            $deleted = [];

            if ($level === null) {
                // Never initialized / no row: nothing to wipe. Still a
                // successful, idempotent owner action.
                return ['level' => $levelCode, 'mode' => $mode, 'deleted' => [], 'admins_affected' => 0];
            }

            $levelId = $level->id;
            $ids = fn (string $table, callable $scope) => Schema::hasTable($table)
                ? $scope(DB::table($table))->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];

            $classIds = $ids('school_classes', fn ($q) => $q->where('school_level_id', $levelId));
            $streamIds = $ids('streams', fn ($q) => $q->whereIn('class_id', $classIds));
            $subjectIds = $ids('subjects', fn ($q) => $q->where('school_level_id', $levelId));
            $studentIds = $ids('students', fn ($q) => $q->where('school_level_id', $levelId)->orWhereIn('class_id', $classIds));
            $teacherIds = $ids('teachers', fn ($q) => $q->where('school_level_id', $levelId));
            $sessionIds = $ids('academic_sessions', fn ($q) => $q->where('school_level_id', $levelId));
            $termIds = $ids('terms', fn ($q) => $q->where('school_level_id', $levelId)->orWhereIn('academic_session_id', $sessionIds));
            $examIds = $ids('exam_sessions', fn ($q) => $q->whereIn('class_id', $classIds));
            $invoiceIds = $ids('invoices', fn ($q) => $q->whereIn('student_id', $studentIds));
            $feeCategoryIds = $ids('fee_categories', fn ($q) => $q->where('school_level_id', $levelId));
            $expenseCategoryIds = $ids('expense_categories', fn ($q) => $q->where('school_level_id', $levelId));
            $gradingScaleIds = $ids('grading_scales', fn ($q) => $q->where('school_level_id', $levelId));
            $reportCardIds = $ids('report_cards', fn ($q) => $q->whereIn('student_id', $studentIds)->orWhereIn('exam_session_id', $examIds));
            $attendanceIds = $ids('attendances', fn ($q) => $q->whereIn('student_id', $studentIds)->orWhereIn('class_id', $classIds));
            $enrollmentIds = $ids('enrollments', fn ($q) => $q->whereIn('student_id', $studentIds)->orWhereIn('class_id', $classIds)->orWhereIn('academic_session_id', $sessionIds));
            $guardianIds = Schema::hasTable('student_guardian')
                ? DB::table('student_guardian')->whereIn('student_id', $studentIds)->pluck('guardian_id')->map(fn ($id) => (int) $id)->unique()->all()
                : [];

            $studentUserIds = $this->userIdsFor('students', $studentIds);
            $teacherUserIds = $this->userIdsFor('teachers', $teacherIds);
            $moduleUserIds = User::query()->where('school_level_id', $levelId)
                ->whereIn('role', [UserRole::Student, UserRole::Teacher])->pluck('id')->all();
            $adminIds = User::query()->where('role', UserRole::LevelAdmin)
                ->where('school_level_id', $levelId)->pluck('id')->all();

            $del = function (string $table, callable $scope) use (&$deleted) {
                if (! Schema::hasTable($table)) {
                    return;
                }
                $count = $scope(DB::table($table))->delete();
                if ($count > 0) {
                    $deleted[$table] = ($deleted[$table] ?? 0) + $count;
                }
            };
            $in = fn (string $column, array $values) => fn ($q) => $q->whereIn($column, $values);
            $levelCol = fn ($q) => $q->where('school_level_id', $levelId);

            // Children first, FK-safe order.
            $del('report_card_audit_logs', $in('report_card_id', $reportCardIds));
            $del('report_cards', $in('id', $reportCardIds));
            $del('report_card_preparations', fn ($q) => $q->whereIn('exam_session_id', $examIds)->orWhereIn('class_id', $classIds));
            $del('report_pins', fn ($q) => $q->whereIn('student_id', $studentIds)->orWhereIn('exam_session_id', $examIds));
            $del('results', fn ($q) => $q->whereIn('student_id', $studentIds)->orWhereIn('exam_session_id', $examIds)->orWhereIn('class_id', $classIds)->orWhereIn('subject_id', $subjectIds));
            $del('result_submissions', fn ($q) => $q->whereIn('exam_session_id', $examIds)->orWhereIn('subject_id', $subjectIds)->orWhereIn('teacher_id', $teacherIds));
            $del('attendance_corrections', $in('attendance_id', $attendanceIds));
            $del('attendances', $in('id', $attendanceIds));
            $del('developmental_observations', fn ($q) => $q->whereIn('student_id', $studentIds)->orWhereIn('class_id', $classIds)->orWhereIn('teacher_id', $teacherIds));
            $del('developmental_milestone_progress', $levelCol);
            $del('nursery_term_summaries', $levelCol);
            $del('payments', $in('invoice_id', $invoiceIds));
            $del('fee_waivers', $in('invoice_id', $invoiceIds));
            $del('invoice_items', $in('invoice_id', $invoiceIds));
            $del('invoices', $in('id', $invoiceIds));
            $del('fee_structures', fn ($q) => $q->whereIn('class_id', $classIds)->orWhereIn('term_id', $termIds)->orWhereIn('fee_category_id', $feeCategoryIds));
            // Archived per-student subject selections (pre-2026-12-30
            // correction) are module data too: wipe with the module.
            if (Schema::hasTable('archived_student_subject_enrollments')) {
                $archivedIds = DB::table('archived_student_subject_enrollments')
                    ->where('school_level_id', $levelId)->pluck('id')->all();
                $del('archived_student_subject_enrollment_changes',
                    $in('student_subject_enrollment_id', $archivedIds));
                $del('archived_student_subject_enrollments', $levelCol);
            }
            $del('enrollment_changes', fn ($q) => $q->whereIn('enrollment_id', $enrollmentIds)->orWhereIn('student_id', $studentIds));
            $del('enrollments', $in('id', $enrollmentIds));
            $del('student_promotions', $in('student_id', $studentIds));
            $del('student_transfers', $in('student_id', $studentIds));
            $del('student_guardian', $in('student_id', $studentIds));
            $del('admissions', fn ($q) => $q->where('school_level_id', $levelId)->orWhereIn('intended_class_id', $classIds));
            $del('timetable_entries', $levelCol);
            $del('class_issues', fn ($q) => $q->where('school_level_id', $levelId)->orWhereIn('class_id', $classIds)->orWhereIn('teacher_id', $teacherIds));
            $del('teacher_assignments', fn ($q) => $q->whereIn('teacher_id', $teacherIds)->orWhereIn('class_id', $classIds)->orWhereIn('academic_session_id', $sessionIds));
            $del('teacher_classes', fn ($q) => $q->whereIn('teacher_id', $teacherIds)->orWhereIn('class_id', $classIds));
            $del('teacher_subjects', fn ($q) => $q->whereIn('teacher_id', $teacherIds)->orWhereIn('subject_id', $subjectIds)->orWhereIn('class_id', $classIds));
            $del('class_subjects', fn ($q) => $q->whereIn('class_id', $classIds)->orWhereIn('subject_id', $subjectIds));
            $del('teacher_level_eligibilities', fn ($q) => $q->where('school_level_id', $levelId)->orWhereIn('teacher_id', $teacherIds));
            $del('teacher_subject_eligibilities', fn ($q) => $q->whereIn('teacher_id', $teacherIds)->orWhereIn('subject_id', $subjectIds));

            // Guardians left with no learner link anywhere are module data;
            // a guardian still linked to another module's learner stays.
            $orphanGuardianIds = [];
            foreach ($guardianIds as $guardianId) {
                if (! DB::table('student_guardian')->where('guardian_id', $guardianId)->exists()) {
                    $orphanGuardianIds[] = $guardianId;
                }
            }
            $guardianUserIds = $this->userIdsFor('guardians', $orphanGuardianIds);
            $del('guardians', $in('id', $orphanGuardianIds));

            $del('students', $in('id', $studentIds));
            $del('teachers', $in('id', $teacherIds));
            $del('exam_sessions', $in('id', $examIds));
            $del('subjects', $in('id', $subjectIds));
            $del('streams', $in('id', $streamIds));
            $del('school_classes', $in('id', $classIds));
            $del('school_level_calendar_overrides', $levelCol);
            $del('terms', $in('id', $termIds));
            $del('academic_sessions', $in('id', $sessionIds));
            $del('expenses', fn ($q) => $q->where('school_level_id', $levelId)->orWhereIn('expense_category_id', $expenseCategoryIds));
            $del('fee_categories', $in('id', $feeCategoryIds));
            $del('expense_categories', $in('id', $expenseCategoryIds));
            $del('grade_bands', $in('grading_scale_id', $gradingScaleIds));
            $del('grading_scales', $in('id', $gradingScaleIds));
            $del('announcements', $levelCol);
            $del('documents', $levelCol);
            $del('administrator_invitations', $levelCol);
            $del('setup_progress', fn ($q) => $q->where('school_level_id', $levelId)->orWhere('scope_key', 'level:'.$levelId));
            $del('developmental_milestones', $levelCol);
            $del('developmental_learning_areas', $levelCol);

            // Module-owned settings (level_{code}_*); shared/legacy keys stay.
            if (Schema::hasTable('school_info')) {
                $prefix = 'level_'.$levelCode.'_';
                $infoIds = DB::table('school_info')->pluck('key', 'id')
                    ->filter(fn ($key) => str_starts_with((string) $key, $prefix))
                    ->keys()->all();
                $del('school_info', $in('id', $infoIds));
            }

            // Login accounts: learners/teachers/guardians of the module are
            // deleted in both modes; administrators per mode.
            $accountIds = array_values(array_unique(array_merge(
                $studentUserIds, $teacherUserIds, $moduleUserIds, $guardianUserIds,
            )));
            $this->revokeSessions(array_merge($accountIds, $adminIds));
            $this->scrubAndSoftDeleteUsers($accountIds);
            if ($accountIds !== []) {
                $deleted['users'] = ($deleted['users'] ?? 0) + count($accountIds);
            }

            if ($mode === 'delete') {
                $this->scrubAndSoftDeleteUsers($adminIds);
                if ($adminIds !== []) {
                    $deleted['users'] = ($deleted['users'] ?? 0) + count($adminIds);
                }
            } else {
                User::query()->whereIn('id', $adminIds)->update([
                    'school_level_id' => null,
                    'bootstrap_pending_at' => now(),
                    'force_password_change' => true,
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
            }

            $level->forceFill([
                'initialized_at' => null,
                'initialized_by' => null,
                'is_active' => false,
            ])->save();

            return [
                'level' => $levelCode,
                'mode' => $mode,
                'deleted' => $deleted,
                'admins_affected' => count($adminIds),
            ];
        });
    }

    public function audit(string $operator, string $action, string $result, ?string $targetType = null, string|int|null $targetId = null, array $details = []): void
    {
        ManageAuditLog::record($operator, $action, $result, $targetType, $targetId, $details);
    }

    private function assertAdministrator(User $user): void
    {
        if (! in_array($user->role, [UserRole::LevelAdmin, UserRole::Admin], true)) {
            throw ValidationException::withMessages([
                'admin' => 'That account is not an administrator.',
            ]);
        }
    }

    private function userIdsFor(string $table, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'user_id')) {
            return [];
        }

        return DB::table($table)->whereIn('id', $ids)->whereNotNull('user_id')
            ->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function revokeSessions(array $userIds): void
    {
        if ($userIds !== [] && Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
        }
    }

    /**
     * Scrubbed soft-delete: identity removed, identifiers freed, login
     * impossible, historical FK references preserved anonymously.
     */
    private function scrubAndSoftDeleteUsers(array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        $emails = User::withTrashed()->whereIn('id', $userIds)->pluck('email')->filter()->all();
        if ($emails !== [] && Schema::hasTable('password_reset_tokens')) {
            DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
        }

        foreach ($userIds as $userId) {
            User::withTrashed()->whereKey($userId)->update([
                'name' => 'Deleted account',
                'email' => 'deleted-'.$userId.'-'.Str::lower(Str::random(8)).'@deleted.invalid',
                'login_id' => null,
                'recovery_contact' => null,
                'password' => Hash::make(Str::random(40)),
                'remember_token' => null,
                'is_active' => false,
                'school_level_id' => null,
                'bootstrap_pending_at' => null,
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
