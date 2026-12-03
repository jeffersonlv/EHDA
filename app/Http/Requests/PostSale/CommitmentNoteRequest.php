<?php

namespace App\Http\Requests\PostSale;

use App\Support\BrazilianNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nota de empenho (plano 3.3). tender_id, company_id, amount e o total das linhas são ignorados: o servidor
 * calcula (R2/R3). "Item vencido, do mesmo edital" e R13 (quantidade acumulada) ficam no CommitmentNoteService.
 */
class CommitmentNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('number'))) {
            $data['number'] = (string) preg_replace('/\s+/u', ' ', trim($this->input('number')));
        }

        $items = $this->input('items');

        if (is_array($items)) {
            $clean = [];

            foreach ($items as $row) {
                if (is_array($row)) {
                    foreach (['tender_item', 'quantity', 'unit_price'] as $field) {
                        if (isset($row[$field]) && is_string($row[$field])) {
                            $row[$field] = trim($row[$field]);
                        }
                    }

                    foreach (['quantity', 'unit_price'] as $field) {
                        if (isset($row[$field]) && is_string($row[$field])) {
                            $row[$field] = $field === 'unit_price' ? BrazilianNumber::parseMoney($row[$field]) : BrazilianNumber::parse($row[$field]);
                        }
                    }

                    unset($row['total'], $row['amount']);
                }

                $clean[] = $row;
            }

            $data['items'] = $clean;
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'number' => ['required', 'string', 'max:40'],
            'issued_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*' => ['array'],
            'items.*.tender_item' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
            'items.*.unit_price' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => __('post_sale.validation.items_required'),
            'items.min' => __('post_sale.validation.items_required'),
            'items.*.quantity.gt' => __('post_sale.validation.quantity_invalid'),
            'items.*.quantity.numeric' => __('post_sale.validation.quantity_invalid'),
            'items.*.quantity.decimal' => __('post_sale.validation.quantity_invalid'),
            'items.*.quantity.max' => __('post_sale.validation.quantity_invalid'),
            'items.*.unit_price.gt' => __('post_sale.validation.zero_value'),
            'items.*.unit_price.numeric' => __('post_sale.validation.price_invalid'),
            'items.*.unit_price.decimal' => __('post_sale.validation.price_invalid'),
            'items.*.unit_price.max' => __('post_sale.validation.out_of_range'),
        ];
    }

    /**
     * Linhas e dados prontos para o serviço.
     *
     * @return array{number: string, issued_at: string, items: list<array<string, string>>}
     */
    public function noteData(): array
    {
        $data = $this->validated();

        return ['number' => $data['number'], 'issued_at' => $data['issued_at'], 'items' => array_values($data['items'])];
    }
}
