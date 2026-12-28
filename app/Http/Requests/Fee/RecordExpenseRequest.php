<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;

class RecordExpenseRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'expense_category_id' => ['required', \App\Support\LevelModule::existsInModule('expense_categories')],
            'term_id'             => ['nullable', \App\Support\LevelModule::existsInModule('terms')],
            'amount'              => ['required', 'numeric', 'min:0.01'],
            'description'         => ['required', 'string', 'max:255'],
            'incurred_on'         => ['required', 'date', 'before_or_equal:today'],
        ];
    }
}
