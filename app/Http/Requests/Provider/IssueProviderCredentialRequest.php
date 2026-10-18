<?php

namespace App\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueProviderCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'label'      => ['required', 'string', 'max:150'],
            'scopes'     => ['required', 'array', 'min:1'],
            'scopes.*'   => [
                'string',
                Rule::in([
                    'installation:read',
                    'health:read',
                    'telemetry:read',
                    'maintenance:cache',
                    'maintenance:queue',
                    'backup:read',
                    'maintenance:mode',
                    'maintenance:service-status',
                ]),
            ],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }
}
