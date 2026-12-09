<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Support\ActingCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar/editar usuário. company_id, is_platform_admin, active, senha e flags nunca vêm do corpo
 * (o controller só lê os campos validados). O perfil é um UUID resolvido na empresa de quem age.
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }

        if ($this->has('phone')) {
            $phone = trim((string) $this->input('phone'));
            $this->merge(['phone' => $phone === '' ? null : $phone]);
        }
    }

    public function messages(): array
    {
        // Não revela se o e-mail existe em outra empresa (REV8-05).
        return ['email.unique' => __('settings.users.email_unavailable')];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
            'phone_is_whatsapp' => ['nullable', 'boolean'],
            'role' => ['required', 'uuid', Rule::exists('roles', 'uuid')->where('company_id', ActingCompany::idFor($this->user()))],
        ];

        // O e-mail é o login: definido na criação e não editável depois.
        if (! $this->route('user') instanceof User) {
            $rules['email'] = ['required', 'email', 'max:190', 'unique:users,email'];
        }

        return $rules;
    }
}
