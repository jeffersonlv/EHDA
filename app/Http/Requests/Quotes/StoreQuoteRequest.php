<?php

namespace App\Http\Requests\Quotes;

use App\Http\Requests\Concerns\ForgetsInput;
use App\Support\BrazilianNumber;
use App\Support\Quotes\QuoteVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Solicitar orçamento (plano 3.3). Produto, item de edital, fornecedores e contatos chegam por UUID
 * e o serviço os resolve no escopo da empresa. company_id, number, status, vínculos e autores nunca
 * vêm do corpo. Sem "Ver" em Editais, tender_item é descartado de toda a entrada.
 */
class StoreQuoteRequest extends FormRequest
{
    use ForgetsInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! QuoteVisibility::for($this->user())->tenders) {
            $this->forgetInput('tender_item');
        }

        $data = [];

        foreach (['reference_quantity', 'target_price', 'target_freight'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = BrazilianNumber::parse($this->input($field));
            }
        }

        foreach (['unit', 'tender_item', 'target_price', 'target_lead_time_days', 'target_freight'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $data[$field] = null;
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = $this->user()->company->today()->toDateString();

        return [
            'product' => ['required', 'uuid'],
            'tender_item' => ['nullable', 'uuid'],
            'requested_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'reference_quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
            'unit' => ['nullable', 'string', 'max:30'],
            'target_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'target_lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'target_freight' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'suppliers' => ['required', 'array', 'min:1', 'max:20'],
            'suppliers.*' => ['uuid', 'distinct'],
            'contacts' => ['array'],
            'contacts.*' => ['nullable', 'uuid'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('suppliers', []) as $uuid) {
                    if (is_string($uuid) && ! is_string(data_get($this->input('contacts'), $uuid))) {
                        $validator->errors()->add("contacts.{$uuid}", __('quotes.validation.contact_required'));
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'requested_at.before_or_equal' => __('quotes.validation.requested_future'),
            'reference_quantity.gt' => __('quotes.validation.quantity_positive'),
            'reference_quantity.numeric' => __('quotes.validation.quantity_positive'),
            'suppliers.required' => __('quotes.validation.suppliers_required'),
            'suppliers.min' => __('quotes.validation.suppliers_required'),
            'suppliers.max' => __('quotes.validation.suppliers_max'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'requested_at' => __('quotes.fields.requested_at'),
            'reference_quantity' => __('quotes.fields.reference_quantity'),
            'target_price' => __('quotes.fields.target_price'),
            'target_lead_time_days' => __('quotes.fields.target_lead_time'),
            'target_freight' => __('quotes.fields.target_freight'),
            'tender_item' => __('quotes.fields.tender_item'),
            'suppliers' => __('quotes.fields.suppliers'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function quoteData(): array
    {
        return array_merge($this->validated(), ['contacts' => array_map('strval', (array) $this->validated('contacts', []))]);
    }
}
