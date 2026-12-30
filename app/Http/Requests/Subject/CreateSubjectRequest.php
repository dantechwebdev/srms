<?php

namespace App\Http\Requests\Subject;

use App\Enums\SubjectCategory;
use App\Models\SchoolLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSubjectRequest extends FormRequest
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
                $validator->errors()->add('section', 'Choose Junior or Senior for a Secondary subject.');
            }
            if ($level && $level->code !== 'secondary' && filled($this->input('inclination'))) {
                $validator->errors()->add('inclination', 'Inclination applies to Secondary subjects only.');
            }
            if ($level && $level->code !== 'secondary' && $this->input('section') !== 'general') {
                $validator->errors()->add('section', 'Nursery and Primary subjects use the General section.');
            }
        });
    }

    public function rules(): array
    {
        return [
            'name'          => ['required', 'string', 'max:150', Rule::unique('subjects', 'name')->where(fn ($query) => $query->where('school_level_id', $this->input('school_level_id'))->where('section', $this->input('section')))->whereNull('deleted_at')],
            'code'          => ['required', 'string', 'max:20', Rule::unique('subjects', 'code')->where(fn ($query) => $query->where('school_level_id', $this->input('school_level_id'))->where('section', $this->input('section')))->whereNull('deleted_at')],
            'school_level_id' => ['required', 'integer', Rule::in([(int) $this->user()->school_level_id])],
            'section' => ['required', Rule::in(['general', 'junior', 'senior'])],
            // Secondary catalogue inclination (Science/Arts/Commercial/
            // General/custom); null = explicit class curriculum only.
            'inclination' => ['nullable', 'string', 'max:50'],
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
