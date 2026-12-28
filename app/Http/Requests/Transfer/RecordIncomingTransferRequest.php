<?php

namespace App\Http\Requests\Transfer;

use App\Support\LevelModule;
use Illuminate\Foundation\Http\FormRequest;

class RecordIncomingTransferRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'student_id'         => ['required', \App\Support\LevelModule::existsInModule('students')],
            'other_school_name'  => ['required', 'string', 'max:255'],
            'transfer_date'      => ['required', 'date'],
            'reason'             => ['nullable', 'string', 'max:1000'],
            'class_id'           => ['nullable', \App\Support\LevelModule::existsInModule('school_classes')],
        ];
    }

    /** Validation messages use the actor module's term (pupil/student). */
    public function attributes(): array
    {
        return ['student_id' => LevelModule::currentLearnerTerm()];
    }
}
