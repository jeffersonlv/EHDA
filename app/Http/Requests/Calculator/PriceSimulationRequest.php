<?php

namespace App\Http\Requests\Calculator;

use App\Enums\QuoteStatus;
use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\PriceSimulation;
use App\Models\Quote;
use App\Models\TenderItem;
use App\Support\BrazilianNumber;
use App\Support\Money;
use App\Support\Pricing\InvalidPriceInput;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\PriceOutOfRange;
use App\Support\Pricing\PriceResult;
use App\Support\Pricing\SimulationVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Prévia, criar e corrigir simulação (M4, 3.3). Números pt-BR viram decimal com ponto; entrada com casas
 * demais é erro (nunca arredondada). Resultados enviados pelo cliente (final_price, net_margin, worth_it…)
 * e company_id/product_id nunca são lidos: o servidor recalcula. Origens: só orçamento respondido e item
 * da empresa, com o "Ver" do módulo; na correção a origem é ignorada (D5).
 */
class PriceSimulationRequest extends FormRequest
{
    use ForgetsInput;

    private ?PriceResult $result = null;

    private ?Quote $quote = null;

    private ?TenderItem $item = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $see = SimulationVisibility::for($this->user());
        $data = [];

        foreach (['cost', 'freight', 'tax_pct', 'margin_pct', 'reference_price', 'quantity'] as $field) {
            if (is_string($this->input($field))) {
                $value = BrazilianNumber::parse($this->input($field));
                $data[$field] = $value === '' && $field === 'reference_price' ? null : $value;
            }
        }

        if (is_string($this->input('title'))) {
            $data['title'] = trim($this->input('title')) === '' ? null : trim($this->input('title'));
        }

        foreach (['quote', 'tender_item'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $data[$field] = null;
            }
        }

        // REV4-05: "from" (simulação de origem de "Salvar como nova") só vale em store, e é só texto.
        if (! is_string($this->input('from')) || ! $this->isMethod('POST')) {
            $this->forgetInput('from');
        }

        $this->forgetInput('final_price', 'net_margin', 'worth_it', 'company_id', 'product_id', 'calculation_version', 'created_by');

        if (! $see->quotes || $this->isMethod('PUT')) {
            $this->forgetInput('quote');
        }

        if (! $see->tenders || $this->isMethod('PUT')) {
            $this->forgetInput('tender_item');
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->user()->company_id;

        return [
            'title' => ['nullable', 'string', 'max:120'],
            'cost' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'freight' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'tax_pct' => ['required', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'margin_pct' => ['required', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'reference_price' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
            'quote' => ['nullable', 'uuid', Rule::exists('quotes', 'uuid')->where('company_id', $companyId)->where('status', QuoteStatus::Answered->value)],
            'tender_item' => ['nullable', 'uuid', Rule::exists('tender_items', 'uuid')->where('company_id', $companyId)],
        ];
    }

    public function messages(): array
    {
        return ['quote.exists' => __('price_simulations.validation.quote_not_answered')];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tax = Money::percentToBasisPoints((string) $this->input('tax_pct'));
            $margin = Money::percentToBasisPoints((string) $this->input('margin_pct'));

            if ($tax === null || $margin === null || $tax + $margin >= PriceCalculator::BASIS) {
                $validator->errors()->add('margin_pct', __('price_simulations.validation.sum'));

                return;
            }

            try {
                $this->result = PriceCalculator::calculate(PriceInput::fromStrings(
                    (string) $this->input('cost'), (string) $this->input('freight'), (string) $this->input('tax_pct'), (string) $this->input('margin_pct'),
                    $this->filled('reference_price') ? (string) $this->input('reference_price') : null, (string) $this->input('quantity'),
                ));
            } catch (PriceOutOfRange) {
                $validator->errors()->add('margin_pct', __('price_simulations.out_of_range'));

                return;
            } catch (InvalidPriceInput $e) {
                $validator->errors()->add($e->field, __('validation.numeric', ['attribute' => $this->attributes()[$e->field] ?? $e->field]));

                return;
            }

            $this->quote = is_string($this->input('quote')) ? Quote::query()->where('uuid', $this->input('quote'))->first() : null;
            $this->item = is_string($this->input('tender_item')) ? TenderItem::query()->where('uuid', $this->input('tender_item'))->first() : null;

            if ($this->quote !== null && $this->item !== null && $this->quote->product_id !== $this->item->product_id) {
                $validator->errors()->add('quote', __('price_simulations.validation.quote_other_product'));
            }
        }];
    }

    /**
     * Entradas validadas (texto com ponto decimal), sem origens.
     *
     * @return array<string, mixed>
     */
    public function inputs(): array
    {
        return $this->safe()->only(['title', 'cost', 'freight', 'tax_pct', 'margin_pct', 'reference_price', 'quantity']);
    }

    /**
     * REV4-05: simulação de origem de "Salvar como nova", resolvida no escopo da empresa (outra empresa ou inexistente:
     * 404). A cópia mantém produto, orçamento e item da original no servidor, sem depender do que o usuário vê.
     */
    public function originSimulation(): ?PriceSimulation
    {
        $from = $this->input('from');

        return is_string($from) && $from !== '' ? PriceSimulation::query()->where('uuid', $from)->firstOrFail() : null;
    }

    public function result(): PriceResult
    {
        return $this->result ?? throw new \LogicException('Validation not run.');
    }

    public function quoteModel(): ?Quote
    {
        return $this->quote;
    }

    public function itemModel(): ?TenderItem
    {
        return $this->item;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('price_simulations.title_field'),
            'cost' => __('price_simulations.cost'),
            'freight' => __('price_simulations.freight'),
            'tax_pct' => __('price_simulations.tax_pct'),
            'margin_pct' => __('price_simulations.margin_pct'),
            'reference_price' => __('price_simulations.reference_price'),
            'quantity' => __('price_simulations.quantity'),
            'quote' => __('price_simulations.origin_quote'),
            'tender_item' => __('price_simulations.origin_tender_item'),
        ];
    }
}
