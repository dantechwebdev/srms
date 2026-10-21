<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;

class RecordOutgoingTransferRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'student_id'         => ['required', 'exists:students,id'],
            'other_school_name'  => ['required', 'string', 'max:255'],
            'transfer_date'      => ['required', 'date'],
            'reason'             => ['nullable', 'string', 'max:1000'],
        ];
    }
}
