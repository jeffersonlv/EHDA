<?php

namespace App\Http\Requests\Lists;

use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\Quote;
use App\Support\Quotes\QuoteVisibility;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Filtros da lista de orçamentos e do CSV (plano 3.3). UUID de outra empresa: lista vazia, sem erro.
 * Sem "Ver" em Editais o filtro tender é descartado de toda a entrada (regra do M1, SEC1-01/R-01).
 */
class QuoteIndexRequest extends ListRequest
{
    use ForgetsInput;

    protected function prepareForValidation(): void
    {
        if (! $this->canSeeTenders()) {
            $this->forgetInput('tender');
        }
    }

    public function canSeeTenders(): bool
    {
        return QuoteVisibility::for($this->user())->tenders;
    }

    protected function filterRules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(Quote::TABS)],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['uuid'],
            'product' => ['nullable', 'uuid'],
            'supplier' => ['nullable', 'uuid'],
            'tender' => ['nullable', 'uuid'],
            'period' => ['nullable', Rule::in(Quote::PERIODS)],
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before:2100-01-01'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $from = $this->input('from');
                $to = $this->input('to');

                if (is_string($from) && is_string($to) && strtotime($from) && strtotime($to) && strtotime($to) > strtotime($from.' +3 years')) {
                    $validator->errors()->add('to', __('quotes.validation.period_too_long'));
                }
            },
        ];
    }

    /**
     * "tab=all" e "period=30" são o padrão: não entram nos filtros (URL limpa).
     */
    public function filters(): array
    {
        $filters = parent::filters();

        if (! $this->canSeeTenders()) {
            unset($filters['tender']);
        }

        if (($filters['tab'] ?? null) === 'all') {
            unset($filters['tab']);
        }

        if ((isset($filters['from']) || isset($filters['to'])) && ($filters['period'] ?? '30') === '30') {
            $filters['period'] = 'custom';
        }

        if (($filters['period'] ?? null) === '30') {
            unset($filters['period']);
        }

        if (($filters['period'] ?? null) !== 'custom') {
            unset($filters['from'], $filters['to']);
        }

        return $filters;
    }
}
