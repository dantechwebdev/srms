<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array(
            $this->user()->role->value,
            ['level_admin', 'teacher'],
            true
        );
    }

    public function rules(): array
    {
        return [
            'status'  => ['required', Rule::enum(AttendanceStatus::class)],
            'remarks' => ['nullable', 'string', 'max:255'],
            'reason'  => ['nullable', 'string', 'max:500'],
        ];
    }
}
