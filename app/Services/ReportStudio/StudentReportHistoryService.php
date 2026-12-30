<?php

namespace App\Services\ReportStudio;

use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\ReportCard;
use App\Models\ReportStudioEvent;
use App\Models\Student;
use App\Models\StudentPhotoRequest;
use App\Models\StudentPromotion;
use App\Models\User;
use App\Services\ProfileImageService;
use App\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Learner-facing report history (Phase 8): own published reports only
 * (current + historical), placements/promotion/attendance/performance
 * history, and photo updates with optional module-admin approval.
 * Issued reports keep their frozen photo — approval never rewrites them.
 */
class StudentReportHistoryService
{
    public function __construct(
        private readonly ProfileImageService $images,
        private readonly SettingsService $settings,
    ) {}

    public function history(Student $student): array
    {
        $cards = ReportCard::withoutGlobalScope('level_module')
            ->where('student_id', $student->id)
            ->where('state', 'published')
            ->orderByDesc('published_at')->get();
        $reports = $cards->map(fn (ReportCard $card) => [
            'id' => $card->id,
            'academic_session' => $card->snapshot['academic_session'] ?? null,
            'term_name' => $card->snapshot['term_name'] ?? null,
            'class' => $card->snapshot['student']['class'] ?? null,
            'stream' => $card->snapshot['student']['stream'] ?? null,
            'arm' => $card->snapshot['student']['arm'] ?? null,
            'inclination' => $card->snapshot['student']['inclination'] ?? null,
            'mean_grade' => $card->snapshot['results']['mean_grade'] ?? null,
            'avg_score' => $card->snapshot['results']['avg_score'] ?? null,
            'position' => ($card->snapshot['is_nursery'] ?? false)
                ? null : ($card->snapshot['results']['position'] ?? null),
            'promotion' => $card->snapshot['promotion'] ?? null,
            'attendance' => $card->snapshot['attendance'] ?? null,
            'published_at' => $card->published_at?->toIso8601String(),
            'is_current' => false,
        ])->all();
        if ($reports) {
            $reports[0]['is_current'] = true;
        }

        $placements = Schema::hasTable('enrollments')
            ? Enrollment::withoutGlobalScope('level_module')
                ->with(['class', 'stream', 'academicSession'])
                ->where('student_id', $student->id)
                ->orderByDesc('id')->get()
                ->map(fn ($e) => [
                    'academic_session' => $e->academicSession?->name,
                    'class' => $e->class?->name,
                    'stream' => $e->stream?->name,
                    'status' => $e->status ?? null,
                ])->all()
            : [];

        $promotions = Schema::hasTable('student_promotions')
            ? StudentPromotion::withoutGlobalScope('level_module')
                ->with(['fromClass', 'toClass'])
                ->where('student_id', $student->id)
                ->orderByDesc('id')->get()
                ->map(fn ($p) => [
                    'from_class' => $p->fromClass?->name,
                    'to_class' => $p->toClass?->name,
                    'decision' => $p->decision ?? $p->status ?? null,
                    'created_at' => $p->created_at?->toIso8601String(),
                ])->all()
            : [];

        // Attendance history from frozen report snapshots + live term count.
        $attendanceHistory = collect($reports)
            ->filter(fn ($r) => $r['attendance'])
            ->map(fn ($r) => [
                'academic_session' => $r['academic_session'],
                'term_name' => $r['term_name'],
                'present' => $r['attendance']['present'] ?? 0,
                'absent' => $r['attendance']['absent'] ?? 0,
                'percentage' => $r['attendance']['percentage'] ?? 0,
            ])->values()->all();

        $performance = collect($reports)->reverse()->values()
            ->map(fn ($r) => [
                'label' => trim(($r['academic_session'] ?? '').' '.($r['term_name'] ?? '')),
                'avg_score' => $r['avg_score'],
                'mean_grade' => $r['mean_grade'],
            ])->all();

        return [
            'reports' => $reports,
            'placements' => $placements,
            'promotions' => $promotions,
            'attendance_history' => $attendanceHistory,
            'performance_history' => $performance,
        ];
    }

    public function photoApprovalRequired(?int $levelId): bool
    {
        return filter_var(
            $this->settings->get('report_photo_approval_required', false, $levelId),
            FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Learner (or admin on their behalf) submits a new photo. When the
     * module requires approval it stays pending; otherwise it applies
     * immediately. Either way a request record is kept for audit.
     */
    public function submitPhoto(User $actor, Student $student, UploadedFile $file): StudentPhotoRequest
    {
        $levelId = $student->school_level_id ?? $student->class?->school_level_id;
        $path = $this->images->store($file, 'students');
        $requiresApproval = $this->photoApprovalRequired($levelId)
            && $actor->role->value === 'student';
        $request = StudentPhotoRequest::create([
            'school_level_id' => $levelId,
            'student_id' => $student->id,
            'photo_path' => $path,
            'previous_photo_path' => $student->photo_path,
            'status' => $requiresApproval ? 'pending' : 'approved',
            'requested_by' => $actor->id,
            'reviewed_by' => $requiresApproval ? null : $actor->id,
            'reviewed_at' => $requiresApproval ? null : now(),
        ]);
        if (! $requiresApproval) {
            $this->images->applyStudentPhotoPath($student, $path);
        }
        ReportStudioEvent::record($levelId, $actor->id,
            $requiresApproval ? 'photo.submitted' : 'photo.applied',
            'student', $student->id, ['request_id' => $request->id]);

        return $request;
    }

    public function decidePhoto(User $admin, StudentPhotoRequest $request, bool $approve,
        ?string $note = null): StudentPhotoRequest
    {
        if ((int) $request->school_level_id !== (int) $admin->school_level_id) {
            throw ValidationException::withMessages([
                'photo_request' => 'This request belongs to another module.']);
        }
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages([
                'photo_request' => 'This photo request has already been decided.']);
        }
        $student = Student::withoutGlobalScope('level_module')->findOrFail($request->student_id);
        if ($approve) {
            $this->images->applyStudentPhotoPath($student, $request->photo_path);
        } else {
            $this->images->deletePhotoPath($request->photo_path);
        }
        $request->update([
            'status' => $approve ? 'approved' : 'rejected',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);
        ReportStudioEvent::record($request->school_level_id, $admin->id,
            $approve ? 'photo.approved' : 'photo.rejected',
            'student', $student->id, ['request_id' => $request->id]);

        return $request->fresh();
    }
}
