<?php

namespace App\Http\Requests\Result;

use Illuminate\Foundation\Http\FormRequest;

class SaveResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()->role->value, ['level_admin', 'teacher'], true);
    }

    public function rules(): array
    {
        return [
            'exam_session_id'      => ['required', 'exists:exam_sessions,id'],
            'class_id'             => ['required', 'exists:school_classes,id'],
            'stream_id'            => ['nullable', 'exists:streams,id'],
            'subject_id'           => ['required', 'exists:subjects,id'],
            'entries'              => ['required', 'array', 'min:1'],
            'entries.*.score'      => ['nullable', 'numeric', 'min:0'],
            // Optional CA/exam split: both components or neither, and
            // their sum becomes the score (enforced in ResultService).
            'entries.*.ca_score'   => ['nullable', 'numeric', 'min:0'],
            'entries.*.exam_score' => ['nullable', 'numeric', 'min:0'],
            'entries.*.is_absent'  => ['boolean'],
            'entries.*.remarks'    => ['nullable', 'string', 'max:255'],
        ];
    }
}
