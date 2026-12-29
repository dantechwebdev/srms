<?php

namespace App\Http\Requests\Student;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'first_name'             => ['required', 'string', 'max:100'],
            'last_name'              => ['required', 'string', 'max:100'],
            'middle_name'            => ['nullable', 'string', 'max:100'],
            'date_of_birth'          => ['required', 'date', 'before:today'],
            'gender'                 => ['required', Rule::enum(Gender::class)],
            'admission_date'         => ['required', 'date'],
            'school_level_id'        => ['required', 'integer', Rule::in([(int) $this->user()->school_level_id])],
            'guardian_name'          => ['required', 'string', 'max:200'],
            'guardian_phone'         => ['required', 'string', 'max:20'],
            'guardian_email'         => ['nullable', 'email', 'max:255'],
            'guardian_relationship'  => ['required', 'string', 'max:50'],
            'address'                => ['nullable', 'string', 'max:500'],
            'external_registration_number' => ['nullable', 'string', 'max:50', Rule::unique('students', 'external_registration_number')->whereNull('deleted_at')],
            'birth_certificate_number' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::enum(\App\Enums\StudentStatus::class)],
            'medical_conditions' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'medication_notes' => ['nullable', 'string', 'max:2000'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'emergency_contact_name' => ['nullable', 'string', 'max:200'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'authorized_pickup_persons' => ['nullable', 'array', 'max:10'],
            'authorized_pickup_persons.*.name' => ['required_with:authorized_pickup_persons', 'string', 'max:200'],
            'authorized_pickup_persons.*.relationship' => ['nullable', 'string', 'max:100'],
            'authorized_pickup_persons.*.phone' => ['nullable', 'string', 'max:40'],
            'previous_school' => ['nullable', 'string', 'max:200'],
        ];
    }
}
