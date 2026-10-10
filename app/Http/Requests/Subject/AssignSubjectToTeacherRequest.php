<?php

namespace App\Http\Requests\Subject;

use Illuminate\Foundation\Http\FormRequest;

class AssignSubjectToTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'subject_id' => ['required', 'exists:subjects,id'],
            'class_id'   => ['required', 'exists:school_classes,id'],
            'stream_id'  => ['nullable', 'exists:streams,id'],
        ];
    }
}
