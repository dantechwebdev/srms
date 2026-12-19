<?php

namespace App\Http\Requests\Subject;

use App\Enums\SubjectCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        $subjectId = $this->route('subject')->id;

        return [
            'name'          => ['required', 'string', 'max:150', Rule::unique('subjects', 'name')->whereNull('deleted_at')->ignore($subjectId)],
            'code'          => ['required', 'string', 'max:20', Rule::unique('subjects', 'code')->ignore($subjectId)],
            'category'      => ['required', Rule::enum(SubjectCategory::class)],
            'description'   => ['nullable', 'string', 'max:500'],
            'is_active'     => ['boolean'],
            'is_compulsory' => ['boolean'],
            'pass_mark'     => ['required', 'integer', 'min:0', 'max:100'],
            'max_mark'      => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
