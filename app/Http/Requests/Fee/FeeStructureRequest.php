<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;

class FeeStructureRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'fee_category_id' => ['required', 'exists:fee_categories,id'],
            'class_id'        => ['required', 'exists:school_classes,id'],
            'term_id'         => ['required', 'exists:terms,id'],
            'amount'          => ['required', 'numeric', 'min:0'],
            'is_mandatory'    => ['boolean'],
        ];
    }
}
