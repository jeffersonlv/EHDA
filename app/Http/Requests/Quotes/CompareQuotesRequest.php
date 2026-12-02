<?php

namespace App\Http\Requests\Quotes;

use App\Http\Requests\Concerns\ForgetsInput;
use App\Support\BrazilianNumber;
use App\Support\Quotes\QuoteVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Parâmetros do comparativo (plano 3.1). Sem "Ver" em Editais, tender_item é descartado de toda a
 * entrada. Quantidade inválida não dá erro: o controller a ignora (usa a do pedido mais recente).
 */
class CompareQuotesRequest extends FormRequest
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

        if (is_string($this->input('quantity'))) {
            $this->merge(['quantity' => BrazilianNumber::parse($this->input('quantity'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product' => ['nullable', 'uuid'],
            'tender_item' => ['nullable', 'uuid'],
            'period' => ['nullable', Rule::in(['30', '60', 'all'])],
            'quantity' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return array_filter($this->validated(), fn ($v) => $v !== null && $v !== '');
    }
}
