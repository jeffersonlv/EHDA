<?php

namespace App\Http\Requests\Lists;

use App\Enums\Module;
use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\Tender;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Filtros da lista/fila de editais e do export (plano 3.3). Órgão de outra empresa: lista vazia.
 * Sem "Ver" em Órgãos (regra do M1, SEC1-01/R-01) o filtro public_body é descartado de toda
 * a entrada e a busca não alcança o órgão.
 */
class TenderIndexRequest extends ListRequest
{
    use ForgetsInput;

    protected function prepareForValidation(): void
    {
        if (! $this->canSeePublicBodies()) {
            $this->forgetInput('public_body');
        }
    }

    public function canSeePublicBodies(): bool
    {
        return app(PermissionResolver::class)->allows($this->user(), Module::PublicBodies);
    }

    protected function filterRules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(Tender::TABS)],
            'view' => ['nullable', Rule::in(Tender::VIEWS)],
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
     * Quadro (kanban) em vez de tabela. Não é filtro: não entra em filters().
     */
    public function isBoard(): bool
    {
        return ($this->input('view') ?? $this->cookie(Tender::VIEW_COOKIE)) === 'board';
    }

    /**
     * "tab=all" e "period=recent" são o padrão: não entram nos filtros (URL limpa).
     */
    public function filters(): array
    {
        $filters = parent::filters();

        // Defesa extra: mesmo que a chave escape da limpeza, não vira filtro sem a permissão.
        if (! $this->canSeePublicBodies()) {
            unset($filters['public_body']);
        }

        if (($filters['tab'] ?? null) === 'all') {
            unset($filters['tab']);
        }

        unset($filters['view']);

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
