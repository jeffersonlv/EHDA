<?php

namespace App\Http\Requests\Lists;

use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\PriceSimulation;
use App\Support\Pricing\SimulationVisibility;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Filtros da lista de simulações salvas e do CSV (M4, 3.2). UUID de outra empresa: lista vazia, sem erro.
 * Sem "Ver" em Editais o filtro tender é descartado de toda a entrada (SEC1-01).
 */
class PriceSimulationIndexRequest extends ListRequest
{
    use ForgetsInput;

    protected function prepareForValidation(): void
    {
        if (! SimulationVisibility::for($this->user())->tenders) {
            $this->forgetInput('tender');
        }
    }

    protected function filterRules(): array
    {
        return [
            'verdict' => ['nullable', Rule::in(PriceSimulation::VERDICTS)],
            'origin' => ['nullable', Rule::in(PriceSimulation::ORIGINS)],
            'tender' => ['nullable', 'uuid'],
            'period' => ['nullable', Rule::in(PriceSimulation::PERIODS)],
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before:2100-01-01'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $from = $this->input('from');
            $to = $this->input('to');

            if (is_string($from) && is_string($to) && strtotime($from) && strtotime($to) && strtotime($to) > strtotime($from.' +3 years')) {
                $validator->errors()->add('to', __('price_simulations.validation.period_too_long'));
            }
        }];
    }

    public function filters(): array
    {
        $filters = parent::filters();

        if ((isset($filters['from']) || isset($filters['to'])) && ($filters['period'] ?? 'all') === 'all') {
            $filters['period'] = 'custom';
        }

        if (($filters['period'] ?? null) === 'all') {
            unset($filters['period']);
        }

        if (($filters['period'] ?? null) !== 'custom') {
            unset($filters['from'], $filters['to']);
        }

        return $filters;
    }
}
