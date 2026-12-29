<?php

namespace App\Services;

use App\DTO\CreateStudentDTO;
use App\DTO\UpdateStudentDTO;
use App\Enums\StudentStatus;
use App\Exceptions\StudentException;
use App\Models\SchoolLevel;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentService
{
    /**
     * Paginated student list with optional filters.
     */
    public function list(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Student::with(['class', 'stream', 'user', 'schoolLevel'])
            ->when(isset($filters['search']), fn($q) => $q->search($filters['search']))
            ->when(isset($filters['class_id']), fn($q) => $q->inClass((int) $filters['class_id']))
            ->when(isset($filters['status']), fn($q) => $q->where('status', StudentStatus::from($filters['status'])))
            ->when(isset($filters['stream_id']), fn($q) => $q->where('stream_id', $filters['stream_id']));

        return $query->orderBy('first_name')->paginate($perPage)->withQueryString();
    }

    /**
     * Create a central student record. Portal credentials are provisioned by the Level Admin.
     *
     * @throws StudentException
     */
    public function create(CreateStudentDTO $dto): Student
    {
        if ($dto->externalRegistrationNumber && Student::where('external_registration_number', $dto->externalRegistrationNumber)->exists()) {
            throw StudentException::externalRegistrationNumberExists($dto->externalRegistrationNumber);
        }

        return DB::transaction(function () use ($dto): Student {
            $student = Student::create([
                'user_id'                => null,
            'school_level_id'        => $dto->schoolLevelId,
                'admission_number'       => app(NurseryFoundationService::class)->nextAdmissionNumber(
                    \App\Models\SchoolLevel::find($dto->schoolLevelId)),
                'first_name'             => $dto->firstName,
                'last_name'              => $dto->lastName,
                'middle_name'            => $dto->middleName,
                'date_of_birth'          => $dto->dateOfBirth,
                'gender'                 => $dto->gender,
                'status'                 => isset($dto->profile['status']) ? StudentStatus::from($dto->profile['status']) : StudentStatus::Active,
                'admission_date'         => $dto->admissionDate,
                'guardian_name'          => $dto->guardianName,
                'guardian_phone'         => $dto->guardianPhone,
                'guardian_email'         => $dto->guardianEmail,
                'guardian_relationship'  => $dto->guardianRelationship,
                'address'                => $dto->address,
                'external_registration_number'           => $dto->externalRegistrationNumber,
                'birth_certificate_number' => $dto->birthCertificateNumber,
                ...array_diff_key($dto->profile, ['status' => true]),
            ]);

            // Session enrollment history from day one; a mid-session
            // admission enrolls on the admission date, never earlier.
            $session = \App\Models\AcademicSession::withoutGlobalScope('level_module')
                ->where('school_level_id', $dto->schoolLevelId)->where('is_current', true)->first();
            if ($session && $student->class_id) {
                \App\Models\Enrollment::firstOrCreate(
                    ['student_id' => $student->id, 'academic_session_id' => $session->id],
                    ['class_id' => $student->class_id, 'stream_id' => $student->stream_id,
                     'status' => 'active',
                     'enrolled_on' => $dto->admissionDate->toDateString(), 'is_returning' => false],
                );
            }

            return $student->load(['class', 'stream', 'user']);
        });
    }

    /**
     * Update an existing student's details.
     */
    public function update(Student $student, UpdateStudentDTO $dto): Student
    {
        if ($dto->externalRegistrationNumber
            && $dto->externalRegistrationNumber !== $student->external_registration_number
            && Student::where('external_registration_number', $dto->externalRegistrationNumber)->where('id', '!=', $student->id)->exists()
        ) {
            throw StudentException::externalRegistrationNumberExists($dto->externalRegistrationNumber);
        }

        $student->update([
            'first_name'             => $dto->firstName,
            'last_name'              => $dto->lastName,
            'middle_name'            => $dto->middleName,
            'date_of_birth'          => $dto->dateOfBirth,
            'gender'                 => $dto->gender,
            'guardian_name'          => $dto->guardianName,
            'guardian_phone'         => $dto->guardianPhone,
            'guardian_email'         => $dto->guardianEmail,
            'guardian_relationship'  => $dto->guardianRelationship,
            'address'                => $dto->address,
            'external_registration_number'           => $dto->externalRegistrationNumber,
            'birth_certificate_number' => $dto->birthCertificateNumber,
            'status'                 => $dto->status,
            ...array_diff_key($dto->profile, ['status' => true]),
        ]);

        return $student->fresh(['class', 'stream', 'user']);
    }

    /**
     * Soft-delete a student. Block if results exist.
     *
     * @throws StudentException
     */
    public function delete(Student $student): void
    {
        if ($student->results()->exists()) {
            throw StudentException::cannotDeleteWithResults();
        }

        DB::transaction(function () use ($student): void {
            // A deleted student must not retain a usable portal account.
            $student->user?->update(['is_active' => false]);
            $student->delete();
        });
    }

    /**
     * Archive a student (status change, preserves record).
     */
    public function archive(Student $student): Student
    {
        $student->update(['status' => StudentStatus::Archived]);
        return $student->fresh();
    }

    /**
     * Restore a student without changing their pre-deletion status.
     * Portal access is enabled only when the restored student is active.
     */
    public function restore(int $id): Student
    {
        return DB::transaction(function () use ($id): Student {
            $student = Student::withTrashed()->lockForUpdate()->findOrFail($id);

            if ($student->external_registration_number
                && Student::where('external_registration_number', $student->external_registration_number)
                    ->where('id', '!=', $student->id)
                    ->exists()
            ) {
                throw StudentException::externalRegistrationNumberExists($student->external_registration_number);
            }

            $student->restore();

            // Preserve the student's pre-deletion status. Only active
            // students should have an enabled portal account after restore.
            $student->user?->update([
                'is_active' => $student->status === StudentStatus::Active,
            ]);

            return $student->fresh(['class', 'stream', 'user']);
        });
    }

}
