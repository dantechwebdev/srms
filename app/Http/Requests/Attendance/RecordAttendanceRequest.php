<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Support\LevelModule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && in_array($this->user()->role, [UserRole::LevelAdmin, UserRole::Teacher], true);
    }

    public function rules(): array
    {
        return [
            'class_id'              => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'stream_id'             => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
            'date'                  => ['required', 'date', 'before_or_equal:today'],
            'entries'               => ['required', 'array', 'min:1'],
            'entries.*.status'      => ['required', Rule::enum(AttendanceStatus::class)],
            'entries.*.remarks'     => ['nullable', 'string', 'max:255'],
            'allow_non_school_day'  => ['boolean'],
            'override_reason'       => ['nullable', 'string', 'max:500', 'required_if:allow_non_school_day,true'],
            'correction_reason'     => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.before_or_equal'    => 'Attendance cannot be recorded for a future date.',
            'entries.required'        => 'At least one '.LevelModule::currentLearnerTerm().' entry is required.',
            'entries.*.status.required' => 'Each '.LevelModule::currentLearnerTerm().' must have a status.',
        ];
    }
}
