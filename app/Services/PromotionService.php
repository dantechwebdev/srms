<?php

namespace App\Services;

use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPromotion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PromotionService
{
    /**
     * Bulk promote all active students in a class to the next class.
     */
    public function bulkPromote(
        int    $fromClassId,
        int    $toClassId,
        int    $fromYear,
        int    $toYear,
        int    $approvedBy,
        string $remarks = '',
    ): Collection {
        $students = Student::where('class_id', $fromClassId)
            ->where('status', StudentStatus::Active)
            ->get();

        $toClass = SchoolClass::findOrFail($toClassId);

        return DB::transaction(function () use ($students, $fromClassId, $toClassId, $fromYear, $toYear, $approvedBy, $remarks) {
            return $students->map(function ($student) use ($fromClassId, $toClassId, $fromYear, $toYear, $approvedBy, $remarks) {
                return $this->promoteStudent(
                    $student, $fromClassId, $toClassId,
                    $student->stream_id, null,
                    $fromYear, $toYear, $approvedBy,
                    PromotionStatus::Promoted, $remarks
                );
            });
        });
    }

    /**
     * Promote a single student to a specific class/stream.
     */
    public function promoteStudent(
        Student         $student,
        int             $fromClassId,
        int             $toClassId,
        ?int            $fromStreamId,
        ?int            $toStreamId,
        int             $fromYear,
        int             $toYear,
        int             $approvedBy,
        PromotionStatus $status = PromotionStatus::Promoted,
        string          $remarks = '',
    ): StudentPromotion {
        return DB::transaction(function () use (
            $student, $fromClassId, $toClassId, $fromStreamId, $toStreamId,
            $fromYear, $toYear, $approvedBy, $status, $remarks
        ): StudentPromotion {
            $previousEnrollmentStatus = match ($status) {
                PromotionStatus::Graduated => 'graduated',
                PromotionStatus::Withdrawn => 'withdrawn',
                PromotionStatus::Transferred => 'transferred',
                PromotionStatus::Repeated => 'repeated',
                default => 'promoted',
            };

            $previousSession = $this->sessionForYear($fromYear, $student->school_level_id);
            if ($previousSession) {
                Enrollment::where('student_id', $student->id)
                    ->where('academic_session_id', $previousSession->id)
                    ->update([
                        'status' => $previousEnrollmentStatus,
                        'left_on' => now()->toDateString(),
                    ]);
            }

            $leavesSchool = in_array($status, [PromotionStatus::Graduated, PromotionStatus::Withdrawn, PromotionStatus::Transferred], true);
            $targetClass = $leavesSchool ? null : SchoolClass::findOrFail($toClassId);
            if ($targetClass && ! $targetClass->school_level_id) {
                throw new InvalidArgumentException('The destination class must belong to a school level before promotion.');
            }
            if ($targetClass && $student->school_level_id
                && (int) $targetClass->school_level_id !== (int) $student->school_level_id) {
                throw new InvalidArgumentException('Promotion stays within one school-level module; use admission or transfer into the destination module.');
            }

            $promotion = StudentPromotion::create([
                'student_id'     => $student->id,
                'from_class_id'  => $fromClassId,
                'to_class_id'    => $leavesSchool ? null : $toClassId,
                'from_stream_id' => $fromStreamId,
                'to_stream_id'   => $toStreamId,
                'from_year'      => $fromYear,
                'to_year'        => $toYear,
                'status'         => $status,
                'remarks'        => $remarks,
                'approved_by'    => $approvedBy,
                'promoted_at'    => now(),
            ]);

            if ($targetClass && in_array($status, [PromotionStatus::Promoted, PromotionStatus::Conditional, PromotionStatus::Repeated, PromotionStatus::Exceptional], true)) {
                $targetSession = $this->sessionForYear($toYear, $targetClass->school_level_id);
                if (! $targetSession) {
                    throw new InvalidArgumentException('Create the destination academic session before approving this promotion.');
                }

                Enrollment::updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_session_id' => $targetSession->id,
                    ],
                    [
                        'class_id' => $targetClass->id,
                        'stream_id' => $toStreamId,
                        'status' => 'active',
                        'enrolled_on' => now()->toDateString(),
                    ]
                );
            }

            // Update student record (module never changes via promotion)
            $newStatus = match($status) {
                PromotionStatus::Graduated => StudentStatus::Graduated,
                PromotionStatus::Withdrawn => StudentStatus::Withdrawn,
                PromotionStatus::Transferred => StudentStatus::Transferred,
                default                    => StudentStatus::Active,
            };

            $student->update([
                'class_id'  => $leavesSchool ? null : $toClassId,
                'stream_id' => $toStreamId,
                'school_level_id' => $student->school_level_id ?? $targetClass?->school_level_id,
                'status'    => $newStatus,
            ]);

            return $promotion;
        });
    }

    private function sessionForYear(int $startYear, ?int $levelId): ?AcademicSession
    {
        $candidates = AcademicSession::withoutGlobalScope('level_module')
            ->where('start_year', $startYear)
            ->get();

        return $candidates->first(fn (AcademicSession $session) => $levelId !== null && (int) $session->school_level_id === $levelId)
            ?? $candidates->first(fn (AcademicSession $session) => $session->school_level_id === null);
    }

    /**
     * List promotions for a class/year with student details.
     */
    public function listForClass(int $classId, ?int $year = null): Collection
    {
        return StudentPromotion::with(['student', 'fromClass', 'toClass', 'approvedBy'])
            ->where('from_class_id', $classId)
            ->when($year, fn($q) => $q->where('from_year', $year))
            ->orderByDesc('promoted_at')
            ->get();
    }

    /**
     * Promotion history for a single student.
     */
    public function historyForStudent(int $studentId): Collection
    {
        return StudentPromotion::with(['fromClass', 'toClass', 'approvedBy'])
            ->where('student_id', $studentId)
            ->orderBy('from_year')
            ->get();
    }
}
