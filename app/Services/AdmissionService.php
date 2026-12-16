<?php

namespace App\Services;

use App\DTO\CreateStudentDTO;
use App\DTO\SubmitAdmissionDTO;
use App\Enums\Gender;
use App\Exceptions\AdmissionException;
use App\Models\Admission;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admissions as a distinct intake workflow, separate from student
 * management itself (mandate: "Admissions" listed alongside, not folded
 * into, student lifecycle management).
 *
 * A prospective student exists only as an `Admission` row — not a
 * `students` row — until an admin approves the application.
 * `StudentService::create()` is reused for the actual student-creation
 * step on approval rather than duplicated here, so admitted students go
 * through exactly the same validated creation path a directly-added
 * student would.
 */
class AdmissionService
{
    public function __construct(private readonly StudentService $students) {}

    public function submit(SubmitAdmissionDTO $dto): Admission
    {
        return Admission::create([
            'reference_number'     => $this->generateReferenceNumber(),
            'first_name'           => $dto->firstName,
            'last_name'            => $dto->lastName,
            'middle_name'          => $dto->middleName,
            'date_of_birth'        => $dto->dateOfBirth,
            'gender'               => $dto->gender,
            'intended_class_id'    => $dto->intendedClassId,
            'academic_session_id'  => $dto->academicSessionId,
            'guardian_name'        => $dto->guardianName,
            'guardian_phone'       => $dto->guardianPhone,
            'guardian_email'       => $dto->guardianEmail,
            'guardian_relationship'=> $dto->guardianRelationship,
            'address'              => $dto->address,
            'previous_school'      => $dto->previousSchool,
            'status'                => 'pending',
        ]);
    }

    public function startReview(Admission $admission, int $reviewerId): Admission
    {
        $admission->update(['status' => 'under_review', 'reviewed_by' => $reviewerId]);

        return $admission->fresh();
    }

    /**
     * Approves an application and creates the actual student record.
     *
     * @throws AdmissionException
     */
    public function approve(Admission $admission, int $reviewerId, ?string $notes = null): Student
    {
        if (in_array($admission->status, ['admitted', 'rejected', 'withdrawn'], true)) {
            throw AdmissionException::alreadyDecided('admitted');
        }

        if (! $admission->intended_class_id) {
            throw AdmissionException::cannotApproveWithoutClass();
        }

        return DB::transaction(function () use ($admission, $reviewerId, $notes): Student {
            $student = $this->students->create(new CreateStudentDTO(
                firstName:             $admission->first_name,
                lastName:              $admission->last_name,
                middleName:            $admission->middle_name,
                dateOfBirth:           $admission->date_of_birth,
                gender:                Gender::from($admission->gender),
                admissionDate:         now(),
                classId:               $admission->intended_class_id,
                streamId:              null,
                guardianName:          $admission->guardian_name,
                guardianPhone:         $admission->guardian_phone,
                guardianEmail:         $admission->guardian_email,
                guardianRelationship:  $admission->guardian_relationship ?? 'Guardian',
                address:               $admission->address,
                externalRegistrationNumber: null,
                birthCertificateNumber: null,
                email:                 null,
                password:              null,
            ));

            $admission->update([
                'status'       => 'admitted',
                'reviewed_by'  => $reviewerId,
                'reviewed_at'  => now(),
                'review_notes' => $notes,
                'student_id'   => $student->id,
            ]);

            return $student;
        });
    }

    /**
     * @throws AdmissionException
     */
    public function reject(Admission $admission, int $reviewerId, string $notes): Admission
    {
        if (in_array($admission->status, ['admitted', 'rejected', 'withdrawn'], true)) {
            throw AdmissionException::alreadyDecided($admission->status);
        }

        $admission->update([
            'status'       => 'rejected',
            'reviewed_by'  => $reviewerId,
            'reviewed_at'  => now(),
            'review_notes' => $notes,
        ]);

        return $admission->fresh();
    }

    public function withdraw(Admission $admission): Admission
    {
        if (in_array($admission->status, ['admitted', 'rejected', 'withdrawn'], true)) {
            throw AdmissionException::alreadyDecided($admission->status);
        }
        $admission->update(['status' => 'withdrawn']);
        return $admission->fresh();
    }

    public function pending(): Collection
    {
        return Admission::pending()->with(['intendedClass', 'academicSession'])->orderBy('created_at')->get();
    }

    private function generateReferenceNumber(): string
    {
        $year = date('Y');
        $last = Admission::where('reference_number', 'like', "ADM-APP-{$year}-%")
            ->orderByDesc('reference_number')->value('reference_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('ADM-APP-%s-%04d', $year, $seq);
    }
}
