<?php

namespace App\Http\Requests\PostSale;

use App\Models\Purchase;
use App\Support\BrazilianNumber;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Compra de item de empenho (plano 3.3). company_id, FKs e delivery_due_at são ignorados. Sem "Ver" em Fornecedores
 * ou Orçamentos o campo é descartado (na edição o vínculo gravado é preservado). Origem do orçamento e produto: serviço.
 */
class PurchaseRequest extends FormRequest
{
    /**
     * REV6-03: autoriza antes de validar (403, não 302). Criar: Margens + Fornecedores + ação; editar: Margens + ação.
     * Compra inexistente na edição segue para o controller (404).
     */
    public function authorize(): bool
    {
        if ($this->isMethod('POST')) {
            return $this->user()->can('create', Purchase::class);
        }

        $purchase = $this->route('commitmentNoteItem')?->purchase;

        return $purchase === null || $this->user()->can('update', $purchase);
    }

    protected function prepareForValidation(): void
    {
        $see = PostSaleVisibility::for($this->user());

        foreach (['company_id', 'commitment_note_item_id', 'supplier_id', 'quote_id', 'delivery_due_at', 'created_by', 'updated_by'] as $key) {
            $this->query->remove($key);
            $this->request->remove($key);
        }

        if (! $see->suppliers) {
            $this->request->remove('supplier');
        }

        if (! $see->quotes) {
            $this->request->remove('quote');
        }

        $data = [];

        foreach (['supplier', 'quote', 'purchased_at', 'delivery_days'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim($this->input($field));
            }
        }

        foreach (['unit_cost', 'freight', 'estimated_tax_pct'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = BrazilianNumber::parse($this->input($field));
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'uuid'],
            'quote' => ['nullable', 'string', 'uuid'],
            'purchased_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'unit_cost' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'freight' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'delivery_days' => ['nullable', 'integer', 'min:0', 'max:999'],
            'estimated_tax_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier.required' => __('post_sale.purchase.supplier_invalid'),
            'supplier.uuid' => __('post_sale.purchase.supplier_invalid'),
            'quote.uuid' => __('post_sale.purchase.quote_not_found'),
            'purchased_at.required' => __('post_sale.purchase.date_invalid'),
            'purchased_at.date_format' => __('post_sale.purchase.date_invalid'),
            'purchased_at.after_or_equal' => __('post_sale.purchase.date_invalid'),
            'purchased_at.before' => __('post_sale.purchase.date_invalid'),
            'unit_cost.*' => __('post_sale.purchase.cost_invalid'),
            'freight.*' => __('post_sale.purchase.freight_invalid'),
            'delivery_days.*' => __('post_sale.purchase.days_invalid'),
            'estimated_tax_pct.*' => __('post_sale.purchase.tax_invalid'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function purchaseData(): array
    {
        return $this->validated();
    }
}
