<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;

class FeeStructureRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'fee_category_id' => ['required', \App\Support\LevelModule::existsInModule('fee_categories')],
            'class_id'        => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'term_id'         => ['required', \App\Support\LevelModule::existsInModule('terms')],
            'amount'          => ['required', 'numeric', 'min:0'],
            'is_mandatory'    => ['boolean'],
        ];
    }
}
