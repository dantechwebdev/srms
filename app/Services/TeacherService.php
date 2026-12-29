<?php

namespace App\Services;

use App\DTO\CreateTeacherDTO;
use App\DTO\TeacherCreationResult;
use App\DTO\UpdateTeacherDTO;
use App\Enums\TeacherStatus;
use App\Enums\UserRole;
use App\Exceptions\TeacherException;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeacherService
{
    /**
     * Paginated teacher list with optional filters.
     */
    public function list(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return Teacher::with(['user', 'classes'])
            ->when(
                isset($filters['search']),
                fn($q) => $q->search($filters['search'])
            )
            ->when(
                isset($filters['status']),
                fn($q) => $q->where('status', TeacherStatus::from($filters['status']))
            )
            ->orderBy('first_name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create a teacher with a mandatory portal user account.
     *
     * @throws TeacherException
     */
    public function create(CreateTeacherDTO $dto): Teacher
    {
        return $this->createWithCredentials($dto)->teacher;
    }

    /**
     * Create a teacher and return their initial credentials exactly once.
     * The temporary password is returned to the issuing administrator only;
     * only its hash is stored in the users table.
     */
    public function createWithCredentials(CreateTeacherDTO $dto): TeacherCreationResult
    {
        if ($dto->externalRegistrationNumber && Teacher::where('external_registration_number', $dto->externalRegistrationNumber)->exists()) {
            throw TeacherException::externalRegistrationNumberExists($dto->externalRegistrationNumber);
        }

        if ($dto->email && Teacher::where('email', $dto->email)->exists()) {
            throw new \InvalidArgumentException("A teacher with email '{$dto->email}' already exists.");
        }

        return DB::transaction(function () use ($dto): TeacherCreationResult {
            // A teacher belongs to exactly one level module: the
            // creating administrator's module.
            $levelId = \App\Support\LevelModule::currentLevelId();
            $temporaryPassword = Str::random(24);
            $user = User::create([
                'school_level_id'       => $levelId,
                'name'                  => trim("{$dto->firstName} {$dto->lastName}"),
                'email'                 => null,
                'login_id'              => $this->generateLoginId(),
                'password'              => Hash::make($temporaryPassword),
                'role'                  => UserRole::Teacher,
                'is_active'             => true,
                'force_password_change' => true,
            ]);

            $teacher = Teacher::create([
                'school_level_id' => $levelId,
                'user_id'        => $user->id,
                'employee_number' => $this->generateEmployeeNumber(),
                'first_name'     => $dto->firstName,
                'last_name'      => $dto->lastName,
                'middle_name'    => $dto->middleName,
                'date_of_birth'  => $dto->dateOfBirth,
                'gender'         => $dto->gender,
                'status'         => TeacherStatus::Active,
                'phone'          => $dto->phone,
                'email'          => $dto->email,
                'qualification'  => $dto->qualification,
                'specialization' => $dto->specialization,
                ...$dto->profile,
                'date_joined'    => $dto->dateJoined,
                'external_registration_number' => $dto->externalRegistrationNumber,
                'national_id'    => $dto->nationalId,
                'address'        => $dto->address,
            ]);

            $teacher->load(['user', 'classes', 'subjects']);

            return new TeacherCreationResult(
                teacher: $teacher,
                loginId: $user->login_id,
                temporaryPassword: $temporaryPassword,
            );
        });
    }

    /**
     * Update teacher profile details.
     *
     * @throws TeacherException
     */
    public function update(Teacher $teacher, UpdateTeacherDTO $dto): Teacher
    {
        if ($dto->externalRegistrationNumber
            && $dto->externalRegistrationNumber !== $teacher->external_registration_number
            && Teacher::where('external_registration_number', $dto->externalRegistrationNumber)->where('id', '!=', $teacher->id)->exists()
        ) {
            throw TeacherException::externalRegistrationNumberExists($dto->externalRegistrationNumber);
        }

        $teacher->update([
            'first_name'     => $dto->firstName,
            'last_name'      => $dto->lastName,
            'middle_name'    => $dto->middleName,
            'date_of_birth'  => $dto->dateOfBirth,
            'gender'         => $dto->gender,
            'status'         => $dto->status,
            'phone'          => $dto->phone,
            'qualification'  => $dto->qualification,
            'specialization' => $dto->specialization,
                ...$dto->profile,
            'date_joined'    => $dto->dateJoined,
            'external_registration_number'     => $dto->externalRegistrationNumber,
            'national_id'    => $dto->nationalId,
            'address'        => $dto->address,
        ]);

        // Sync user name if user exists
        $teacher->user?->update([
            'name' => trim("{$dto->firstName} {$dto->lastName}"),
        ]);

        return $teacher->fresh(['user', 'classes', 'subjects']);
    }

    /**
     * Assign a teacher to a class. Optionally mark them as class teacher.
     *
     * @throws TeacherException
     */
    public function assignToClass(Teacher $teacher, SchoolClass $class, bool $isClassTeacher = false): void
    {
        app(TeacherEligibilityService::class)->assertEligibleForClass($teacher, $class);

        if ($isClassTeacher) {
            // Ensure no other teacher is class teacher for this class
            $existing = $class->teachers()
                ->wherePivot('is_class_teacher', true)
                ->where('teachers.id', '!=', $teacher->id)
                ->first();

            if ($existing) {
                throw TeacherException::classAlreadyHasClassTeacher($class->name);
            }
        }

        $teacher->classes()->syncWithoutDetaching([
            $class->id => ['is_class_teacher' => $isClassTeacher],
        ]);

        // If making class teacher, ensure only one
        if ($isClassTeacher) {
            DB::table('teacher_classes')
                ->where('class_id', $class->id)
                ->where('teacher_id', '!=', $teacher->id)
                ->update(['is_class_teacher' => false]);
        }
    }

    /**
     * Remove a teacher from a class assignment.
     */
    public function removeFromClass(Teacher $teacher, SchoolClass $class): void
    {
        $teacher->classes()->detach($class->id);
    }

    /**
     * Soft-delete a teacher and deactivate their user account.
     */
    public function delete(Teacher $teacher): void
    {
        DB::transaction(function () use ($teacher): void {
            $teacher->user?->update(['is_active' => false]);
            $teacher->classes()->detach();
            $teacher->subjects()->detach();
            $teacher->delete();
        });
    }

    /**
     * Restore a teacher without changing their employment status.
     * Portal access is enabled only when the restored teacher is active.
     */
    public function restore(int $id): Teacher
    {
        return DB::transaction(function () use ($id): Teacher {
            $teacher = Teacher::withTrashed()->lockForUpdate()->findOrFail($id);

            if ($teacher->external_registration_number
                && Teacher::where('external_registration_number', $teacher->external_registration_number)
                    ->where('id', '!=', $teacher->id)
                    ->exists()
            ) {
                throw TeacherException::externalRegistrationNumberExists($teacher->external_registration_number);
            }

            $teacher->restore();

            // Do not turn an inactive, suspended, resigned, or retired
            // teacher into an active one merely by restoring the record.
            $teacher->user?->update([
                'is_active' => $teacher->status === TeacherStatus::Active,
            ]);

            return $teacher->fresh(['user', 'classes', 'subjects']);
        });
    }

    /**
     * Generate a permanent, unique Login ID for the teacher portal.
     */
    private function generateLoginId(): string
    {
        do {
            $loginId = 'SRM-TCH-' . Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }

    /**
     * Generate a unique sequential employee number.
     * Format: TCH-YYYY-NNN
     */
    private function generateEmployeeNumber(): string
    {
        $year = now()->year;
        $last = Teacher::withTrashed()
            ->where('employee_number', 'like', "TCH-{$year}-%")
            ->orderByDesc('employee_number')
            ->lockForUpdate()
            ->value('employee_number');

        $sequence = $last ? ((int) Str::afterLast($last, '-')) + 1 : 1;

        return sprintf('TCH-%d-%03d', $year, $sequence);
    }
}
