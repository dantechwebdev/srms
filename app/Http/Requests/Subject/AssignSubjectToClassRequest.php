<?php

namespace App\Http\Requests\Subject;

use Illuminate\Foundation\Http\FormRequest;

class AssignSubjectToClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'class_id'   => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'subject_id' => ['required', \App\Support\LevelModule::existsInModule('subjects')],
        ];
    }
}
