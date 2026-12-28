<?php

namespace App\Services;

use App\DTO\StudentPortalAccountCreationResult;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

class StudentPortalAccountService
{
    /**
     * Issue a portal account for a student already allocated to a level.
     * The caller must enforce Level Admin ownership of that student.
     * Plaintext credentials are returned once and are never persisted.
     */
    public function issue(Student $student): StudentPortalAccountCreationResult
    {
        return DB::transaction(function () use ($student): StudentPortalAccountCreationResult {
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);

            if ($student->user_id) {
                throw new InvalidArgumentException('This student already has a portal account.');
            }

            if (! $student->school_level_id) {
                throw new InvalidArgumentException('The student must be allocated to a school level before portal access is issued.');
            }

            if (! $student->class_id) {
                throw new InvalidArgumentException('Assign the student to a class before issuing portal access.');
            }

            $class = SchoolClass::findOrFail($student->class_id);
            if ((int) $class->school_level_id !== (int) $student->school_level_id) {
                throw new InvalidArgumentException('The student class must belong to the student school level before portal access is issued.');
            }

            if ($student->status !== StudentStatus::Active) {
                throw new InvalidArgumentException('Only active students can receive portal access.');
            }

            $loginId = $this->generateLoginId();
            $temporaryPassword = Str::random(24);

            $user = User::create([
                'school_level_id' => $student->school_level_id,
                'name' => $student->full_name,
                'email' => null,
                'login_id' => $loginId,
                'password' => Hash::make($temporaryPassword),
                'role' => UserRole::Student,
                'is_active' => true,
                'force_password_change' => true,
            ]);

            $student->user()->associate($user);
            $student->save();

            return new StudentPortalAccountCreationResult(
                student: $student->fresh(['user', 'class', 'stream']),
                loginId: $loginId,
                temporaryPassword: $temporaryPassword,
            );
        });
    }

    private function generateLoginId(): string
    {
        do {
            $loginId = 'SRM-STU-' . Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }
}
