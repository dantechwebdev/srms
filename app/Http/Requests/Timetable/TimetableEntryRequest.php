<?php

namespace App\Http\Requests\Timetable;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TimetableEntryRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'class_id'   => ['required', 'exists:school_classes,id'],
            'stream_id'  => ['nullable', 'exists:streams,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'teacher_id' => ['required', 'exists:teachers,id'],
            'period_id'  => ['required', 'exists:periods,id'],
            'term_id'    => ['required', 'exists:terms,id'],
            'weekday'    => ['required', 'integer', Rule::in([1, 2, 3, 4, 5, 6, 7])],
            'room'       => ['nullable', 'string', 'max:100'],
        ];
    }
}
