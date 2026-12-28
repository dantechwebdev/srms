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
            'subject_id' => ['required', \App\Support\LevelModule::existsInModule('subjects')],
            'class_id'   => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'stream_id'  => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
        ];
    }
}
