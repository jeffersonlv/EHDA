<?php

namespace App\Http\Requests\Lists;

use App\Models\Tender;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Filtros da lista/fila de editais e do export (plano 3.3). Órgão de outra empresa: lista vazia.
 */
class TenderIndexRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(Tender::TABS)],
            'public_body' => ['nullable', 'uuid'],
            'period' => ['nullable', Rule::in(Tender::PERIODS)],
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
                    $validator->errors()->add('to', __('tenders.validation.period_too_long'));
                }
            },
        ];
    }

    /**
     * "tab=all" e "period=recent" são o padrão: não entram nos filtros (URL limpa).
     */
    public function filters(): array
    {
        $filters = parent::filters();

        if (($filters['tab'] ?? null) === 'all') {
            unset($filters['tab']);
        }

        // Datas preenchidas sem escolher o período valem como "Personalizado".
        if ((isset($filters['from']) || isset($filters['to'])) && in_array($filters['period'] ?? 'recent', ['recent'], true)) {
            $filters['period'] = 'custom';
        }

        if (($filters['period'] ?? null) === 'recent') {
            unset($filters['period']);
        }

        if (($filters['period'] ?? null) !== 'custom') {
            unset($filters['from'], $filters['to']);
        }

        return $filters;
    }
}
