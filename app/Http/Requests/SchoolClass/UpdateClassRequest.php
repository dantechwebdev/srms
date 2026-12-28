<?php

namespace App\Http\Requests\SchoolClass;

use App\Models\SchoolLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $level = SchoolLevel::find($this->input('school_level_id'));
            if ($level?->code === 'secondary' && ! in_array($this->input('section'), ['junior', 'senior'], true)) {
                $validator->errors()->add('section', 'Choose Junior or Senior for a Secondary class.');
            }
            if ($level && $level->code !== 'secondary' && $this->input('section') !== 'general') {
                $validator->errors()->add('section', 'Nursery and Primary classes use the General section.');
            }
        });
    }

    public function rules(): array
    {
        $classId = $this->route('class')->id;

        return [
            'name'      => ['required', 'string', 'max:100', Rule::unique('school_classes', 'name')->where(fn ($q) => $q->where('school_level_id', $this->user()->school_level_id))->ignore($classId)],
            'level'     => ['nullable', 'string', 'max:50'],
            'school_level_id' => ['required', 'integer', Rule::in([(int) $this->user()->school_level_id])],
            'section' => ['required', Rule::in(['general', 'junior', 'senior'])],
            'capacity'  => ['required', 'integer', 'min:1', 'max:200'],
            'is_active' => ['boolean'],
        ];
    }
}
