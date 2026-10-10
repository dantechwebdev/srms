<?php

namespace App\Http\Requests\SchoolClass;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        $classId = $this->route('class')->id;

        return [
            'name'      => ['required', 'string', 'max:100', Rule::unique('school_classes', 'name')->ignore($classId)],
            'level'     => ['nullable', 'string', 'max:50'],
            'capacity'  => ['required', 'integer', 'min:1', 'max:200'],
            'is_active' => ['boolean'],
        ];
    }
}
