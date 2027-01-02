<?php

namespace App\Http\Requests\Settings;

use App\Support\BrazilianNumber;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Aceita "8,5" (pt-BR) além de "8.5"; vazio vira null (sem padrão).
        $pct = $this->input('default_tax_pct');

        if (is_string($pct)) {
            $this->merge(['default_tax_pct' => trim($pct) === '' ? null : BrazilianNumber::parse($pct)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'document_alert_days' => ['required', 'integer', 'min:1', 'max:365'],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
            'phone_is_whatsapp' => ['nullable', 'boolean'],
            'input_formatting' => ['nullable', 'boolean'],
            'default_tax_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
        ];
    }
}
