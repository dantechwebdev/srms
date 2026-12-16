<?php

namespace App\Services;

use App\DTO\RecordTransferDTO;
use App\Enums\StudentStatus;
use App\Exceptions\TransferException;
use App\Models\Student;
use App\Models\StudentTransfer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Student transfers as a distinct workflow (listed separately from
 * promotion in the build mandate), richer than the bare `transferred`
 * status PromotionService's ledger can record — this captures which
 * school, when, and why.
 *
 * `outgoing`: an existing student leaves for another school. Marks the
 * student `Transferred` (a terminal status, like Graduated) and records
 * the destination.
 *
 * `incoming`: a student arriving from another school. The student record
 * itself is created the normal way (directly, or via AdmissionService —
 * an incoming transfer is still an admission), and this call attaches
 * the transfer record noting where they came from. Kept as an explicit,
 * separate action rather than folded into admission so the originating
 * school is always captured as real transfer history, not just a free-text
 * "previous_school" field on the admission application.
 */
class TransferService
{
    /**
     * @throws TransferException
     */
    public function recordOutgoing(RecordTransferDTO $dto): StudentTransfer
    {
        $student = Student::findOrFail($dto->studentId);

        if ($student->status === StudentStatus::Transferred) {
            throw TransferException::cannotTransferOutAlreadyTransferredStudent();
        }

        return DB::transaction(function () use ($student, $dto): StudentTransfer {
            $transfer = StudentTransfer::create([
                'student_id'         => $student->id,
                'direction'          => 'outgoing',
                'other_school_name'  => $dto->otherSchoolName,
                'transfer_date'      => $dto->transferDate,
                'reason'             => $dto->reason,
                'class_id'           => $student->class_id,
                'processed_by'       => $dto->processedBy,
            ]);

            $student->update(['status' => StudentStatus::Transferred]);

            return $transfer;
        });
    }

    public function recordIncoming(RecordTransferDTO $dto): StudentTransfer
    {
        return DB::transaction(function () use ($dto): StudentTransfer {
            $student = Student::whereKey($dto->studentId)->lockForUpdate()->firstOrFail();
            if ($student->status === StudentStatus::Transferred) {
                throw TransferException::cannotTransferOutAlreadyTransferredStudent();
            }
            if ($dto->classId) {
                $student->update(['class_id' => $dto->classId]);
            }

            return StudentTransfer::create([
            'student_id'         => $student->id,
            'direction'          => 'incoming',
            'other_school_name'  => $dto->otherSchoolName,
            'transfer_date'      => $dto->transferDate,
            'reason'             => $dto->reason,
            'class_id'           => $dto->classId ?? $student->class_id,
            'processed_by'       => $dto->processedBy,
            ])->load(['student', 'class', 'processedBy']);
        });
    }

    public function historyForStudent(int $studentId): Collection
    {
        return StudentTransfer::where('student_id', $studentId)
            ->with(['class', 'processedBy'])
            ->orderByDesc('transfer_date')
            ->get();
    }

    public function recent(int $limit = 50): Collection
    {
        return StudentTransfer::with(['student', 'class'])
            ->orderByDesc('transfer_date')
            ->limit($limit)
            ->get();
    }
}
