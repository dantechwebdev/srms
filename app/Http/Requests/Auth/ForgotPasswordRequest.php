<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mirrors LoginRequest's identifier handling: an email address or a
 * school-issued Login ID, submitted as `identifier` (or `email`).
 * Whether the identifier matches an account is never revealed here.
 */
class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email'      => ['required_without:identifier', 'nullable', 'string', 'email', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'identifier.required_without' => 'Email address or Login ID is required.',
            'email.required_without'      => 'Email address or Login ID is required.',
        ];
    }

    public function identifier(): string
    {
        return trim((string) ($this->validated('identifier') ?? $this->validated('email')));
    }
}
