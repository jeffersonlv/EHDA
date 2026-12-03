<?php

namespace App\Http\Requests\Account;

use App\Enums\DigestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Preferências de alertas por e-mail do próprio usuário (A03b). Só o que está no formulário; o usuário vem da sessão.
 */
class AlertPreferencesRequest extends FormRequest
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
            'enabled' => ['nullable', 'boolean'],
            'types' => ['nullable', 'array', 'max:10'],
            'types.*' => ['string', Rule::enum(DigestType::class)],
        ];
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_values(array_unique((array) $this->validated('types', [])));
    }
}
