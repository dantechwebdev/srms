<?php

namespace App\DTO;

use Illuminate\Support\Carbon;

final readonly class SubmitAdmissionDTO
{
    public function __construct(
        public string  $firstName,
        public string  $lastName,
        public ?string $middleName,
        public Carbon  $dateOfBirth,
        public string  $gender,
        public ?int    $intendedClassId,
        public ?int    $academicSessionId,
        public string  $guardianName,
        public string  $guardianPhone,
        public ?string $guardianEmail,
        public ?string $guardianRelationship,
        public ?string $address,
        public ?string $previousSchool,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            firstName:          $data['first_name'],
            lastName:           $data['last_name'],
            middleName:         $data['middle_name'] ?? null,
            dateOfBirth:        Carbon::parse($data['date_of_birth']),
            gender:             $data['gender'],
            intendedClassId:    $data['intended_class_id'] ?? null,
            academicSessionId:  $data['academic_session_id'] ?? null,
            guardianName:       $data['guardian_name'],
            guardianPhone:      $data['guardian_phone'],
            guardianEmail:      $data['guardian_email'] ?? null,
            guardianRelationship: $data['guardian_relationship'] ?? null,
            address:            $data['address'] ?? null,
            previousSchool:     $data['previous_school'] ?? null,
        );
    }
}
