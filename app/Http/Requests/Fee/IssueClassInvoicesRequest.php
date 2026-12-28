<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;

class IssueClassInvoicesRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'term_id'  => ['required', \App\Support\LevelModule::existsInModule('terms')],
        ];
    }
}
