<?php

namespace App\Services;

use App\DTO\CreateStudentDTO;
use App\DTO\UpdateStudentDTO;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Exceptions\StudentException;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StudentService
{
    /**
     * Paginated student list with optional filters.
     */
    public function list(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Student::with(['class', 'stream', 'user'])
            ->when(isset($filters['search']), fn($q) => $q->search($filters['search']))
            ->when(isset($filters['class_id']), fn($q) => $q->inClass((int) $filters['class_id']))
            ->when(isset($filters['status']), fn($q) => $q->where('status', StudentStatus::from($filters['status'])))
            ->when(isset($filters['stream_id']), fn($q) => $q->where('stream_id', $filters['stream_id']));

        return $query->orderBy('first_name')->paginate($perPage)->withQueryString();
    }

    /**
     * Create a student and optionally a portal user account.
     *
     * @throws StudentException
     */
    public function create(CreateStudentDTO $dto): Student
    {
        if ($dto->externalRegistrationNumber && Student::where('external_registration_number', $dto->externalRegistrationNumber)->exists()) {
            throw StudentException::externalRegistrationNumberExists($dto->externalRegistrationNumber);
        }

        return DB::transaction(function () use ($dto): Student {
            $user = null;

            if ($dto->email) {
                $user = User::create([
                    'name'     => trim("{$dto->firstName} {$dto->lastName}"),
                    'email'    => null,
                    'login_id' => $this->generateLoginId(),
                    'password' => Hash::make(Str::random(24)),
                    'role'     => UserRole::Student,
                    'is_active' => true,
                    'force_password_change' => true,
                ]);
            }

            $student = Student::create([
                'user_id'                => $user?->id,
                'admission_number'       => $this->generateAdmissionNumber(),
                'first_name'             => $dto->firstName,
                'last_name'              => $dto->lastName,
                'middle_name'            => $dto->middleName,
                'date_of_birth'          => $dto->dateOfBirth,
                'gender'                 => $dto->gender,
                'status'                 => StudentStatus::Active,
                'class_id'               => $dto->classId,
                'stream_id'              => $dto->streamId,
                'admission_date'         => $dto->admissionDate,
                'guardian_name'          => $dto->guardianName,
                'guardian_phone'         => $dto->guardianPhone,
                'guardian_email'         => $dto->guardianEmail,
                'guardian_relationship'  => $dto->guardianRelationship,
                'address'                => $dto->address,
                'external_registration_number'           => $dto->externalRegistrationNumber,
                'birth_certificate_number' => $dto->birthCertificateNumber,
            ]);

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
            'class_id'               => $dto->classId,
            'stream_id'              => $dto->streamId,
            'guardian_name'          => $dto->guardianName,
            'guardian_phone'         => $dto->guardianPhone,
            'guardian_email'         => $dto->guardianEmail,
            'guardian_relationship'  => $dto->guardianRelationship,
            'address'                => $dto->address,
            'external_registration_number'           => $dto->externalRegistrationNumber,
            'birth_certificate_number' => $dto->birthCertificateNumber,
            'status'                 => $dto->status,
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

    /**
     * Generate a permanent, unique Login ID for the student portal.
     */
    private function generateLoginId(): string
    {
        do {
            $loginId = 'SRM-STU-' . Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }

    /**
     * Generate a unique sequential admission number.
     * Format: ADM-YYYY-NNNN
     */
    private function generateAdmissionNumber(): string
    {
        $year  = now()->year;
        $last  = Student::withTrashed()
            ->where('admission_number', 'like', "ADM-{$year}-%")
            ->orderByDesc('admission_number')
            ->lockForUpdate()
            ->value('admission_number');

        $sequence = $last ? ((int) Str::afterLast($last, '-')) + 1 : 1;

        return sprintf('ADM-%d-%04d', $year, $sequence);
    }
}
