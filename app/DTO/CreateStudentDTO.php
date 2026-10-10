<?php

namespace App\DTO;

use App\Enums\Gender;
use Illuminate\Support\Carbon;

final readonly class CreateStudentDTO
{
    public function __construct(
        public string         $firstName,
        public string         $lastName,
        public ?string        $middleName,
        public Carbon         $dateOfBirth,
        public Gender         $gender,
        public Carbon         $admissionDate,
        public ?int           $classId,
        public ?int           $streamId,
        public string         $guardianName,
        public string         $guardianPhone,
        public ?string        $guardianEmail,
        public string         $guardianRelationship,
        public ?string        $address,
        public ?string        $externalRegistrationNumber,
        public ?string        $birthCertificateNumber,
        public ?string        $email,
        public ?string        $password,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            firstName:             $data['first_name'],
            lastName:              $data['last_name'],
            middleName:            $data['middle_name'] ?? null,
            dateOfBirth:           Carbon::parse($data['date_of_birth']),
            gender:                Gender::from($data['gender']),
            admissionDate:         Carbon::parse($data['admission_date']),
            classId:               $data['class_id'] ?? null,
            streamId:              $data['stream_id'] ?? null,
            guardianName:          $data['guardian_name'],
            guardianPhone:         $data['guardian_phone'],
            guardianEmail:         $data['guardian_email'] ?? null,
            guardianRelationship:  $data['guardian_relationship'],
            address:               $data['address'] ?? null,
            externalRegistrationNumber: $data['external_registration_number'] ?? null,
            birthCertificateNumber: $data['birth_certificate_number'] ?? null,
            email:                 $data['email'] ?? null,
            password:              $data['password'] ?? null,
        );
    }
}
