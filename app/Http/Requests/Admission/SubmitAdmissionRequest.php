<?php

namespace App\Http\Requests\Admission;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitAdmissionRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'first_name'             => ['required', 'string', 'max:100'],
            'last_name'              => ['required', 'string', 'max:100'],
            'middle_name'            => ['nullable', 'string', 'max:100'],
            'date_of_birth'          => ['required', 'date', 'before:today'],
            'gender'                 => ['required', Rule::enum(Gender::class)],
            'intended_class_id'      => ['nullable', \App\Support\LevelModule::existsInModule('school_classes')],
            'academic_session_id'    => ['nullable', \App\Support\LevelModule::existsInModule('academic_sessions')],
            'guardian_name'          => ['required', 'string', 'max:200'],
            'guardian_phone'         => ['required', 'string', 'max:20'],
            'guardian_email'         => ['nullable', 'email', 'max:255'],
            'guardian_relationship'  => ['nullable', 'string', 'max:50'],
            'address'                => ['nullable', 'string', 'max:500'],
            'previous_school'        => ['nullable', 'string', 'max:255'],
        ];
    }
}
