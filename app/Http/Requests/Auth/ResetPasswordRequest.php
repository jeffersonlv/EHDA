<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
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
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function credentials(): array
    {
        return [
            'email' => mb_strtolower(trim((string) $this->validated('email'))),
            'password' => (string) $this->validated('password'),
            'password_confirmation' => (string) $this->input('password_confirmation'),
            'token' => (string) $this->validated('token'),
        ];
    }
}
