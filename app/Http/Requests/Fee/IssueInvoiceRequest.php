<?php

namespace App\Http\Requests\Fee;

use App\Support\LevelModule;
use Illuminate\Foundation\Http\FormRequest;

class IssueInvoiceRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'student_id' => ['required', \App\Support\LevelModule::existsInModule('students')],
            'term_id'    => ['required', \App\Support\LevelModule::existsInModule('terms')],
            'due_date'   => ['nullable', 'date'],
        ];
    }

    /** Validation messages use the actor module's term (pupil/student). */
    public function attributes(): array
    {
        return ['student_id' => LevelModule::currentLearnerTerm()];
    }
}
