<?php

namespace App\Http\Requests\Teacher;

use Illuminate\Foundation\Http\FormRequest;

class AssignClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'class_id'        => ['required', 'exists:school_classes,id'],
            'is_class_teacher' => ['boolean'],
        ];
    }
}
