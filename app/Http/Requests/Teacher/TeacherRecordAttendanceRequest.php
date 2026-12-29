<?php

namespace App\Http\Requests\Teacher;

use App\Http\Requests\Attendance\RecordAttendanceRequest;
use App\Services\TeacherAccessService;

/**
 * Same validation rules as the admin attendance request, but authorization
 * is object-level: the caller must be the class teacher of the specific
 * class in the request, not merely "a teacher".
 */
class TeacherRecordAttendanceRequest extends RecordAttendanceRequest
{
    public function authorize(): bool
    {
        return app(TeacherAccessService::class)->canRecordAttendance(
            $this->user(), (int) $this->input('class_id'),
            $this->input('stream_id') ? (int) $this->input('stream_id') : null);
    }
}
