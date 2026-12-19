<?php

namespace App\Http\Requests\Subject;

use App\Enums\SubjectCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'name'          => ['required', 'string', 'max:150', Rule::unique('subjects', 'name')->whereNull('deleted_at')],
            'code'          => ['required', 'string', 'max:20', Rule::unique('subjects', 'code')->whereNull('deleted_at')],
            'category'      => ['required', Rule::enum(SubjectCategory::class)],
            'description'   => ['nullable', 'string', 'max:500'],
            'is_active'     => ['boolean'],
            'is_compulsory' => ['boolean'],
            'pass_mark'     => ['required', 'integer', 'min:0', 'max:100'],
            'max_mark'      => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'This subject code is already in use.',
            'name.unique' => 'A subject with this name already exists.',
        ];
    }
}
