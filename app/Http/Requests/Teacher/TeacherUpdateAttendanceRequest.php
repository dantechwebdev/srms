<?php

namespace App\Http\Requests\Teacher;

use App\Http\Requests\Attendance\UpdateAttendanceRequest;
use App\Services\TeacherAccessService;

/**
 * Editing a single attendance record: the caller must be the class teacher
 * of the class that record belongs to. The class is read from the stored
 * record, never from the request body.
 */
class TeacherUpdateAttendanceRequest extends UpdateAttendanceRequest
{
    public function authorize(): bool
    {
        $attendance = $this->route('attendance');

        return $attendance !== null
            && app(TeacherAccessService::class)->canRecordAttendance($this->user(), (int) $attendance->class_id);
    }
}
