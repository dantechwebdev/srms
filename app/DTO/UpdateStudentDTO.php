<?php

namespace App\DTO;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use Illuminate\Support\Carbon;

final readonly class UpdateStudentDTO
{
    public function __construct(
        public string         $firstName,
        public string         $lastName,
        public ?string        $middleName,
        public Carbon         $dateOfBirth,
        public Gender         $gender,
        public string         $guardianName,
        public string         $guardianPhone,
        public ?string        $guardianEmail,
        public string         $guardianRelationship,
        public ?string        $address,
        public ?string        $externalRegistrationNumber,
        public ?string        $birthCertificateNumber,
        public StudentStatus  $status,
        public array          $profile = [],
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            firstName:             $data['first_name'],
            lastName:              $data['last_name'],
            middleName:            $data['middle_name'] ?? null,
            dateOfBirth:           Carbon::parse($data['date_of_birth']),
            gender:                Gender::from($data['gender']),
            guardianName:          $data['guardian_name'],
            guardianPhone:         $data['guardian_phone'],
            guardianEmail:         $data['guardian_email'] ?? null,
            guardianRelationship:  $data['guardian_relationship'],
            address:               $data['address'] ?? null,
            externalRegistrationNumber: $data['external_registration_number'] ?? null,
            birthCertificateNumber: $data['birth_certificate_number'] ?? null,
            status:                StudentStatus::from($data['status']),
            profile: array_intersect_key($data, array_flip(['medical_conditions','allergies','medication_notes','blood_group','emergency_contact_name','emergency_contact_phone','authorized_pickup_persons','previous_school','status'])),
        );
    }
}
