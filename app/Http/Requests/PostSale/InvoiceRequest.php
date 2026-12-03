<?php

namespace App\Http\Requests\PostSale;

use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\Invoice;
use App\Support\BrazilianNumber;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nota fiscal do empenho (plano M5 3.3, A03a). company_id, FKs e autores são ignorados; o valor de cada item da NF
 * nunca vem do cliente (R2, serviço). Sem "Margens" o tributo real é descartado da entrada: o valor gravado é preservado.
 */
class InvoiceRequest extends FormRequest
{
    use ForgetsInput;

    /**
     * Autoriza antes de validar (403, não 302). NF inexistente na edição segue para o controller (404).
     */
    public function authorize(): bool
    {
        if ($this->isMethod('POST')) {
            return $this->user()->can('create', Invoice::class);
        }

        $invoice = $this->route('commitmentNote')?->invoice;

        return $invoice === null || $this->user()->can('update', $invoice);
    }

    protected function prepareForValidation(): void
    {
        $this->forgetInput('company_id', 'commitment_note_id', 'created_by', 'updated_by');

        if (! PostSaleVisibility::for($this->user())->financials) {
            $this->forgetInput('items');
        }

        $data = [];

        foreach (['number', 'issued_at'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim($this->input($field));
            }
        }

        if (is_string($this->input('amount'))) {
            $data['amount'] = BrazilianNumber::parse($this->input('amount'));
        }

        if (is_array($this->input('items'))) {
            $data['items'] = array_map(fn ($row) => is_array($row) ? [
                'commitment_note_item' => is_string($row['commitment_note_item'] ?? null) ? trim($row['commitment_note_item']) : ($row['commitment_note_item'] ?? null),
                'tax_pct' => is_string($row['tax_pct'] ?? null) ? BrazilianNumber::parse($row['tax_pct']) : ($row['tax_pct'] ?? null),
            ] : $row, $this->input('items'));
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
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'items' => ['sometimes', 'array', 'max:300'],
            'items.*.commitment_note_item' => ['required', 'string', 'uuid'],
            'items.*.tax_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number.*' => __('post_sale.invoice.number_invalid'),
            'issued_at.*' => __('post_sale.invoice.date_invalid'),
            'amount.*' => __('post_sale.invoice.amount_invalid'),
            'items.*' => __('post_sale.invoice.items_invalid'),
            'items.*.tax_pct.*' => __('post_sale.invoice.tax_invalid'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function invoiceData(): array
    {
        return $this->validated();
    }
}
