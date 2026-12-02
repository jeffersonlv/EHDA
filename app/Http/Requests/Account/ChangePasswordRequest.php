<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Minha senha (M6b, 5.3): senha atual + nova forte (mesma regra do ehda:create-admin, mínimo 12), diferente da atual.
 */
class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:200', 'current_password'],
            'password' => ['required', 'string', 'max:200', 'confirmed', 'different:current_password', Password::defaults(), 'min:12'],
        ];
    }

    public function messages(): array
    {
        return ['current_password.current_password' => __('auth.password')];
    }
}
