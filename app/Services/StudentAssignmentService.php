<?php

namespace App\Services;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\EnrollmentChange;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Student;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StudentAssignmentService
{
    /**
     * Assign a student to a class within the acting Level Admin's level.
     * Reassignments update the current-session enrollment and write an
     * immutable change record before changing the current placement.
     */
    public function assign(
        User $actor,
        Student $student,
        int $classId,
        ?int $streamId = null,
        ?string $reason = null,
    ): Enrollment {
        if ($actor->role !== UserRole::LevelAdmin || ! $actor->school_level_id) {
            throw new InvalidArgumentException('Only a Level Admin can assign '.LevelModule::learnerTermForLevelId($actor->school_level_id, plural: true).' to classes.');
        }

        if ((int) $student->school_level_id !== (int) $actor->school_level_id) {
            throw new InvalidArgumentException('This '.LevelModule::learnerTermForStudent($student).' is outside your assigned school level.');
        }

        $class = SchoolClass::active()->whereKey($classId)->firstOrFail();
        if ((int) $class->school_level_id !== (int) $actor->school_level_id) {
            throw new InvalidArgumentException('You can only assign '.LevelModule::learnerTermForLevelId($actor->school_level_id, plural: true).' to classes in your school level.');
        }

        if ($streamId && ! Stream::active()->whereKey($streamId)->where('class_id', $class->id)->exists()) {
            throw new InvalidArgumentException('Choose a stream that belongs to the selected class.');
        }

        if ($student->status !== StudentStatus::Active) {
            throw new InvalidArgumentException('Only active '.LevelModule::learnerTermForStudent($student, plural: true).' can be assigned to a class.');
        }

        $session = AcademicSession::current()->first();
        if (! $session) {
            throw new InvalidArgumentException('A current academic session must be configured before class placement.');
        }

        return DB::transaction(function () use ($actor, $student, $class, $streamId, $reason, $session): Enrollment {
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);
            $enrollment = Enrollment::query()
                ->where('student_id', $student->id)
                ->where('academic_session_id', $session->id)
                ->lockForUpdate()
                ->first();

            if ($enrollment) {
                $samePlacement = (int) $enrollment->class_id === (int) $class->id
                    && (int) $enrollment->stream_id === (int) $streamId;
                if ($samePlacement) {
                    return $enrollment->load(['class', 'stream']);
                }

                if (! $reason || trim($reason) === '') {
                    throw new InvalidArgumentException('Provide a reason when changing an existing class placement.');
                }

                EnrollmentChange::create([
                    'enrollment_id' => $enrollment->id,
                    'student_id' => $student->id,
                    'previous_class_id' => $enrollment->class_id,
                    'new_class_id' => $class->id,
                    'previous_stream_id' => $enrollment->stream_id,
                    'new_stream_id' => $streamId,
                    'changed_by' => $actor->id,
                    'reason' => trim($reason),
                    'changed_at' => now(),
                ]);

                $enrollment->update([
                    'class_id' => $class->id,
                    'stream_id' => $streamId,
                    'status' => 'active',
                ]);
            } else {
                $enrollment = Enrollment::create([
                    'student_id' => $student->id,
                    'academic_session_id' => $session->id,
                    'class_id' => $class->id,
                    'stream_id' => $streamId,
                    'status' => 'active',
                    'enrolled_on' => now()->toDateString(),
                ]);
            }

            $student->update([
                'class_id' => $class->id,
                'stream_id' => $streamId,
            ]);

            return $enrollment->fresh(['class', 'stream']);
        });
    }
}
