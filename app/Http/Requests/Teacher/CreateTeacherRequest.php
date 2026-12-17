<?php

namespace App\Http\Requests\Teacher;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'first_name'    => ['required', 'string', 'max:100'],
            'last_name'     => ['required', 'string', 'max:100'],
            'middle_name'   => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender'        => ['required', Rule::enum(Gender::class)],
            'date_joined'   => ['required', 'date'],
            'phone'         => ['required', 'string', 'max:20'],
            'email'         => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'      => ['nullable', Password::min(8)],
            'qualification' => ['nullable', 'string', 'max:200'],
            'specialization'=> ['nullable', 'string', 'max:200'],
            'external_registration_number' => ['nullable', 'string', 'max:50', Rule::unique('teachers', 'external_registration_number')->whereNull('deleted_at')],
            'national_id'   => ['nullable', 'string', 'max:20'],
            'address'       => ['nullable', 'string', 'max:500'],
        ];
    }
}
