<?php

namespace App\Http\Requests\Student;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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
            'class_id'               => ['nullable', 'exists:school_classes,id'],
            'stream_id'              => ['nullable', 'exists:streams,id'],
            'guardian_name'          => ['required', 'string', 'max:200'],
            'guardian_phone'         => ['required', 'string', 'max:20'],
            'guardian_email'         => ['nullable', 'email', 'max:255'],
            'guardian_relationship'  => ['required', 'string', 'max:50'],
            'address'                => ['nullable', 'string', 'max:500'],
            'external_registration_number' => ['nullable', 'string', 'max:50', Rule::unique('students', 'external_registration_number')->whereNull('deleted_at')],
            'birth_certificate_number' => ['nullable', 'string', 'max:50'],
            // Portal account (optional)
            'email'                  => ['nullable', 'email', 'unique:users,email'],
            'password'               => ['nullable', 'required_with:email', Password::min(8)],
        ];
    }
}
