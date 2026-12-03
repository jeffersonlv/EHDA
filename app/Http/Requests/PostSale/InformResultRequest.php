<?php

namespace App\Http\Requests\PostSale;

use App\Enums\TenderItemResult;
use App\Support\BrazilianNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Informar resultado (plano 3.3). Linhas por UUID do item; o item ser DESTE edital, a sessão já ter passado e
 * a trava por empenho são conferidas no TenderResultService. awarded_total e result_informed_* nunca são lidos.
 * "Aplicar a todos" sem JS (botão apply_all_submit): só valida o resultado escolhido; o controller reexibe sem gravar.
 */
class InformResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function applyingToAll(): bool
    {
        return $this->has('apply_all_submit');
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        $clean = [];

        foreach ($items as $row) {
            if (is_array($row)) {
                foreach (['uuid', 'result', 'position'] as $field) {
                    if (isset($row[$field]) && is_string($row[$field])) {
                        $row[$field] = trim($row[$field]) === '' ? null : trim($row[$field]);
                    }
                }

                $row['awarded_unit_price'] = isset($row['awarded_unit_price']) && is_string($row['awarded_unit_price']) && trim($row['awarded_unit_price']) !== ''
                    ? BrazilianNumber::parseMoney(trim($row['awarded_unit_price']))
                    : null;
                unset($row['awarded_total']);
            }

            $clean[] = $row;
        }

        $this->merge(['items' => $clean]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->applyingToAll()) {
            return [
                'apply_all' => ['required', Rule::enum(TenderItemResult::class)->except([TenderItemResult::Pending])],
                'items' => ['nullable', 'array', 'max:300'],
                'items.*' => ['array'],
                'items.*.uuid' => ['nullable', 'string'],
                'items.*.result' => ['nullable', 'string'],
                'items.*.position' => ['nullable', 'string'],
                'items.*.awarded_unit_price' => ['nullable', 'string'],
            ];
        }

        return [
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*' => ['array'],
            'items.*.uuid' => ['required', 'uuid'],
            'items.*.result' => ['required', Rule::enum(TenderItemResult::class)],
            'items.*.position' => ['nullable', 'integer', 'between:1,999'],
            'items.*.awarded_unit_price' => ['nullable', 'required_if:items.*.result,won', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.awarded_unit_price.required_if' => __('post_sale.validation.price_required'),
            'items.*.awarded_unit_price.gt' => __('post_sale.validation.zero_value'),
            'items.*.awarded_unit_price.numeric' => __('post_sale.validation.price_invalid'),
            'items.*.awarded_unit_price.decimal' => __('post_sale.validation.price_invalid'),
            'items.*.awarded_unit_price.max' => __('post_sale.validation.out_of_range'),
            'items.*.position.integer' => __('post_sale.validation.position_invalid'),
            'items.*.position.between' => __('post_sale.validation.position_invalid'),
        ];
    }
}
