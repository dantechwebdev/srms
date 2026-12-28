<?php

namespace App\Http\Requests\Fee;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Accountant-equivalent role does not exist yet in this build's
        // three-role set; payments are admin-recorded for now (see
        // README/CHANGELOG note under Fees for the intended Accountant
        // role once staff roles beyond Admin/Teacher exist).
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'invoice_id'        => ['required', \App\Support\LevelModule::existsInModule('invoices')],
            'amount'            => ['required', 'numeric', 'min:0.01'],
            'channel'           => ['required', Rule::in(['cash', 'bank_transfer', 'card', 'online', 'other'])],
            'gateway_reference' => ['nullable', 'string', 'max:150'],
            'paid_on'           => ['required', 'date', 'before_or_equal:today'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ];
    }
}
