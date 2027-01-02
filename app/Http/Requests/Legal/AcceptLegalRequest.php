<?php

namespace App\Http\Requests\Legal;

use App\Services\Legal\LegalAcceptanceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcceptLegalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a rota exige login e empresa; cada um só aceita por si
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'accept' => ['accepted'],
            // Página aberta antes de uma versão nova: o aceite não pode valer para um texto que não foi mostrado.
            'version' => ['required', Rule::in([LegalAcceptanceService::version()])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accept.accepted' => __('legal.accept.required'),
            'version.*' => __('legal.accept.outdated'),
        ];
    }
}
