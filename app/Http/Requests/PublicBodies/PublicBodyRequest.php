<?php

namespace App\Http\Requests\PublicBodies;

use App\Models\PublicBody;
use App\Support\Cnpj;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar/editar órgão público: nome obrigatório; dados complementares opcionais.
 * O CNPJ nunca bloqueia: dígito inválido ou repetido só gera aviso no controller.
 */
class PublicBodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('cnpj');

        $this->merge(['cnpj' => is_string($raw) && trim($raw) !== '' ? Cnpj::normalize($raw) : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:190',
                Rule::unique('public_bodies', 'name')->where('company_id', $this->user()->company_id)->ignore($this->route('publicBody')?->getKey()),
            ],
            'cnpj' => ['nullable', 'string', 'max:20'],
            'sphere' => ['nullable', 'string', Rule::in(PublicBody::SPHERES)],
            'power' => ['nullable', 'string', Rule::in(PublicBody::POWERS)],
            'state' => ['nullable', 'string', Rule::in(PublicBody::STATES)],
            'city' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'responsible_name' => ['nullable', 'string', 'max:120'],
            'responsible_contact' => ['nullable', 'string', 'max:120'],
            'purchase_portal' => ['nullable', 'url:http,https', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
