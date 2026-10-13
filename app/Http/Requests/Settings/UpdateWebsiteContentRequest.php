<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWebsiteContentRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()->is_admin; }

    public function rules(): array
    {
        return [
            'website_enabled'    => ['boolean'],
            'website_tagline'    => ['nullable', 'string', 'max:255'],
            'website_about'      => ['nullable', 'string', 'max:5000'],
            'website_admissions' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
