<?php

namespace App\Http\Requests\PublicBodies;

use App\Models\PublicBody;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar/editar órgão público. UASG: 6 dígitos, única na empresa (ADR-0013).
 */
class PublicBodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'uasg' => is_string($this->input('uasg')) ? trim($this->input('uasg')) : $this->input('uasg'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('publicBody');

        return [
            'name' => ['required', 'string', 'max:190'],
            'buying_unit' => ['required', 'string', 'max:190'],
            'uasg' => [
                'required',
                'string',
                'regex:/^\d{6}$/',
                Rule::unique('public_bodies', 'uasg')
                    ->where('company_id', $this->user()->company_id)
                    ->ignore($current instanceof PublicBody ? $current->getKey() : null),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'uasg.regex' => __('public_bodies.validation.uasg_digits'),
            'uasg.unique' => __('public_bodies.validation.uasg_unique'),
        ];
    }
}
