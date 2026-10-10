<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyWaiverRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'amount'      => ['required', 'numeric', 'min:0.01'],
            'reason_type' => ['required', Rule::in(['scholarship', 'discount', 'staff_ward', 'hardship', 'other'])],
            'reason'      => ['nullable', 'string', 'max:500'],
        ];
    }
}
