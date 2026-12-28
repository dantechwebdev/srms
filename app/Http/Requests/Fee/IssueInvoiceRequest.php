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
            'student_id' => ['required', 'exists:students,id'],
            'term_id'    => ['required', 'exists:terms,id'],
            'due_date'   => ['nullable', 'date'],
        ];
    }

    /** Validation messages use the actor module's term (pupil/student). */
    public function attributes(): array
    {
        return ['student_id' => LevelModule::currentLearnerTerm()];
    }
}
