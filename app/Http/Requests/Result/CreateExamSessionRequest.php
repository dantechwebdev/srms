<?php

namespace App\Http\Requests\Result;

use App\Enums\ExamType;
use App\Enums\Term;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateExamSessionRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'name'       => ['required', 'string', 'max:150'],
            'exam_type'  => ['required', Rule::enum(ExamType::class)],
            'term'       => ['required', Rule::enum(Term::class)],
            'year'       => ['required', 'integer', 'min:2000', 'max:2100'],
            'class_id'   => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'start_date' => ['nullable', 'date'],
            'end_date'   => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }
}
