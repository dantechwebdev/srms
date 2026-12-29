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
            'exam_session_id'      => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'class_id'             => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'stream_id'            => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
            'subject_id'           => ['required', \App\Support\LevelModule::existsInModule('subjects')],
            'entries'              => ['required', 'array', 'min:1'],
            'entries.*.score'      => ['nullable', 'numeric', 'min:0'],
            // Optional CA/exam split: both components or neither, and
            // their sum becomes the score (enforced in ResultService).
            'entries.*.ca_score'   => ['nullable', 'numeric', 'min:0'],
            'entries.*.exam_score' => ['nullable', 'numeric', 'min:0'],
            'entries.*.is_absent'  => ['boolean'],
            // scored|absent|exempt|not_applicable|missing — a genuine
            // zero is 'scored' with score 0 (Primary Phase A).
            'entries.*.score_state' => ['nullable', 'in:scored,absent,exempt,not_applicable,missing'],
            'entries.*.remarks'    => ['nullable', 'string', 'max:255'],
            // Component-level entry (Nursery configured components);
            // maxima + ownership enforced in ResultService.
            'entries.*.components' => ['nullable', 'array'],
            'entries.*.components.*.score' => ['nullable', 'numeric', 'min:0'],
            'entries.*.components.*.rating' => ['nullable', 'string', 'max:40'],
            'entries.*.rating' => ['nullable', 'string', 'max:40'],
            'entries.*.amendment_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
