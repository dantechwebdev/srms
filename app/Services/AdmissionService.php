<?php

namespace App\Services;

use App\DTO\CreateStudentDTO;
use App\DTO\SubmitAdmissionDTO;
use App\Enums\Gender;
use App\Exceptions\AdmissionException;
use App\Models\Admission;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdmissionService
{
    public function __construct(private readonly StudentService $students) {}

    public function submit(SubmitAdmissionDTO $dto): Admission
    {
        return DB::transaction(function () use ($dto): Admission {
            $year = now()->format('Y');
            $last = Admission::where('reference_number', 'like', "ADM-APP-{$year}-%")
                ->lockForUpdate()->orderByDesc('reference_number')->value('reference_number');
            $sequence = $last ? ((int) substr($last, -4)) + 1 : 1;

            return Admission::create([
                'reference_number' => sprintf('ADM-APP-%s-%04d', $year, $sequence),
                'first_name' => $dto->firstName,
                'last_name' => $dto->lastName,
                'middle_name' => $dto->middleName,
                'date_of_birth' => $dto->dateOfBirth,
                'gender' => $dto->gender,
                'intended_class_id' => $dto->intendedClassId,
                'academic_session_id' => $dto->academicSessionId,
                'guardian_name' => $dto->guardianName,
                'guardian_phone' => $dto->guardianPhone,
                'guardian_email' => $dto->guardianEmail,
                'guardian_relationship' => $dto->guardianRelationship,
                'address' => $dto->address,
                'previous_school' => $dto->previousSchool,
                'status' => 'pending',
            ]);
        });
    }

    public function startReview(Admission $admission, int $reviewerId): Admission
    {
        return DB::transaction(function () use ($admission, $reviewerId): Admission {
            $record = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($record);
            $record->update(['status' => 'under_review', 'reviewed_by' => $reviewerId]);
            return $record->fresh();
        });
    }

    public function approve(Admission $admission, int $reviewerId, ?string $notes = null): Student
    {
        return DB::transaction(function () use ($admission, $reviewerId, $notes): Student {
            $record = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($record);
            if (! $record->intended_class_id) {
                throw AdmissionException::cannotApproveWithoutClass();
            }

            if (! $record->intended_class_id) {
                throw AdmissionException::cannotApproveWithoutClass();
            }

            $intendedClass = SchoolClass::findOrFail($record->intended_class_id);
            if (! $intendedClass->school_level_id) {
                throw AdmissionException::intendedClassNotAllocatedToLevel();
            }

            $student = $this->students->create(new CreateStudentDTO(
                firstName: $record->first_name,
                lastName: $record->last_name,
                middleName: $record->middle_name,
                dateOfBirth: $record->date_of_birth,
                gender: Gender::from($record->gender),
                admissionDate: now(),
                schoolLevelId: (int) $intendedClass->school_level_id,
                guardianName: $record->guardian_name,
                guardianPhone: $record->guardian_phone,
                guardianEmail: $record->guardian_email,
                guardianRelationship: $record->guardian_relationship ?? 'Guardian',
                address: $record->address,
                externalRegistrationNumber: null,
                birthCertificateNumber: null,
            ));

            $record->update([
                'status' => 'admitted',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'review_notes' => $notes,
                'student_id' => $student->id,
            ]);

            return $student;
        });
    }

    public function reject(Admission $admission, int $reviewerId, string $notes): Admission
    {
        return DB::transaction(function () use ($admission, $reviewerId, $notes): Admission {
            $record = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($record);
            $record->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);
            return $record->fresh();
        });
    }

    public function withdraw(Admission $admission): Admission
    {
        return DB::transaction(function () use ($admission): Admission {
            $record = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($record);
            $record->update(['status' => 'withdrawn']);
            return $record->fresh();
        });
    }

    public function pending(): Collection
    {
        return Admission::pending()->with(['intendedClass', 'academicSession'])->orderBy('created_at')->get();
    }

    private function assertOpen(Admission $admission): void
    {
        if (in_array($admission->status, ['admitted', 'rejected', 'withdrawn'], true)) {
            throw AdmissionException::alreadyDecided($admission->status);
        }
    }
}
