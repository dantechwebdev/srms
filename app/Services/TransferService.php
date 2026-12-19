<?php

namespace App\Services;

use App\DTO\RecordTransferDTO;
use App\Enums\StudentStatus;
use App\Exceptions\TransferException;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentTransfer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransferService
{
    public function recordOutgoing(RecordTransferDTO $dto): StudentTransfer
    {
        return DB::transaction(function () use ($dto): StudentTransfer {
            $student = Student::whereKey($dto->studentId)->lockForUpdate()->firstOrFail();
            if ($student->status === StudentStatus::Transferred) {
                throw TransferException::cannotTransferOutAlreadyTransferredStudent();
            }

            $transfer = StudentTransfer::create([
                'student_id' => $student->id,
                'direction' => 'outgoing',
                'other_school_name' => $dto->otherSchoolName,
                'transfer_date' => $dto->transferDate,
                'reason' => $dto->reason,
                'class_id' => $student->class_id,
                'processed_by' => $dto->processedBy,
            ]);
            $student->update(['status' => StudentStatus::Transferred]);
            $student->user?->update(['is_active' => false]);

            return $transfer->load(['student', 'class', 'processedBy']);
        });
    }

    public function recordIncoming(RecordTransferDTO $dto): StudentTransfer
    {
        return DB::transaction(function () use ($dto): StudentTransfer {
            $student = Student::whereKey($dto->studentId)->lockForUpdate()->firstOrFail();
            $wasTransferred = $student->status === StudentStatus::Transferred;

            if ($dto->classId) {
                $destinationClass = SchoolClass::findOrFail($dto->classId);
                if (! $destinationClass->school_level_id) {
                    throw TransferException::destinationClassNotAllocatedToLevel();
                }

                $student->update([
                    'class_id' => $destinationClass->id,
                    'school_level_id' => $destinationClass->school_level_id,
                ]);
            }

            if ($wasTransferred) {
                $student->update(['status' => StudentStatus::Active]);
                $student->user?->update(['is_active' => true]);
            }

            return StudentTransfer::create([
                'student_id' => $student->id,
                'direction' => 'incoming',
                'other_school_name' => $dto->otherSchoolName,
                'transfer_date' => $dto->transferDate,
                'reason' => $dto->reason,
                'class_id' => $dto->classId ?? $student->class_id,
                'processed_by' => $dto->processedBy,
            ])->load(['student', 'class', 'processedBy']);
        });
    }

    public function historyForStudent(int $studentId): Collection
    {
        return StudentTransfer::where('student_id', $studentId)
            ->with(['class', 'processedBy'])
            ->orderByDesc('transfer_date')->get();
    }

    public function recent(int $limit = 50): Collection
    {
        return StudentTransfer::with(['student', 'class', 'processedBy'])
            ->orderByDesc('transfer_date')->limit($limit)->get();
    }
}
