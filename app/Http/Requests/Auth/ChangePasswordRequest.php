<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->force_password_change;
    }

    public function rules(): array
    {
        $rules = [
            'current_password' => ['required', 'string', 'current_password'],
            'password'         => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ];

        if ($this->user()?->role !== UserRole::Admin) {
            $rules['recovery_method'] = ['required', 'in:email,phone'];
            $rules['recovery_contact'] = [
                'required',
                'string',
                'max:255',
                $this->input('recovery_method') === 'email'
                    ? 'email'
                    : 'regex:/^\\+?[0-9\\s().-]{7,20}$/',
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'The current password you entered is incorrect.',
            'password.confirmed'                => 'Password confirmation does not match.',
            'recovery_method.required'         => 'Choose a recovery method.',
            'recovery_contact.required'        => 'Enter your recovery contact.',
        ];
    }
}
