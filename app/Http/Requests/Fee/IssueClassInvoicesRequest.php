<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;

class IssueClassInvoicesRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'class_id' => ['required', 'exists:school_classes,id'],
            'term_id'  => ['required', 'exists:terms,id'],
        ];
    }
}
