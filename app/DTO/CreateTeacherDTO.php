<?php

namespace App\DTO;

use App\Enums\Gender;
use Illuminate\Support\Carbon;

final readonly class CreateTeacherDTO
{
    public function __construct(
        public string        $firstName,
        public string        $lastName,
        public ?string       $middleName,
        public Carbon        $dateOfBirth,
        public Gender        $gender,
        public Carbon        $dateJoined,
        public string        $phone,
        public ?string       $qualification,
        public ?string       $specialization,
        public ?string       $externalRegistrationNumber,
        public ?string       $nationalId,
        public ?string       $address,
        // Portal account
        public string        $email,
        public ?string       $password,
        public array       $profile = [],
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            firstName:       $data['first_name'],
            lastName:        $data['last_name'],
            middleName:      $data['middle_name'] ?? null,
            dateOfBirth:     Carbon::parse($data['date_of_birth']),
            gender:          Gender::from($data['gender']),
            dateJoined:      Carbon::parse($data['date_joined']),
            phone:           $data['phone'],
            qualification:   $data['qualification'] ?? null,
            specialization:  $data['specialization'] ?? null,
            externalRegistrationNumber: $data['external_registration_number'] ?? null,
            nationalId:      $data['national_id'] ?? null,
            address:         $data['address'] ?? null,
            email:           $data['email'],
            password:        $data['password'] ?? null,
            profile: array_intersect_key($data, array_flip(['emergency_contact_name','emergency_contact_phone','next_of_kin','years_of_experience','employment_type'])),
        );
    }
}
