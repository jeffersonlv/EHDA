<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;
use App\Services\Dashboard\BillingAnalytics;
use Illuminate\Support\Facades\Validator;

/**
 * Análises de faturamento do painel (só leitura): indicadores, faturado e empenhado por mês, ranking de órgãos
 * e de fornecedores. Cada bloco já vem filtrado pelas permissões de quem pede, dentro do BillingAnalytics;
 * esta ferramenta não cria regra própria. Rankings limitados a 10 itens.
 */
class BillingAnalyticsTool extends BaseTool
{
    private const RANKING_MAX = 10;

    public function name(): string
    {
        return 'billing_analytics';
    }

    public function description(): string
    {
        return 'Análises de faturamento do painel: indicadores (faturado, empenhado, em aberto, aproveitamento em editais, entregas no prazo), '
            .'valores por mês e os 10 primeiros órgãos e fornecedores. Período em AAAA-MM (de/ate); padrão são os últimos 6 meses. '
            .'Mostra só o que o seu usuário pode ver.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'de' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}$', 'description' => 'Mês inicial, AAAA-MM.'],
                'ate' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}$', 'description' => 'Mês final, AAAA-MM.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, [
            'de' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'ate' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ])->validate();

        [$from, $to] = BillingAnalytics::range($args['de'] ?? null, $args['ate'] ?? null, $company);

        $panel = app(BillingAnalytics::class)->for($user, $from, $to);

        $data = [
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'kpis' => array_map(fn (array $kpi) => [
                'label' => $kpi['label'],
                'value' => $kpi['value'],
                'caption' => $kpi['caption'],
            ], $panel['kpis']),
            'months' => array_map(fn (array $month) => [
                'month' => $month['key'],
                'value' => $month['value'],
            ], $panel['months']),
            'orgs' => $panel['orgs'] === null ? null : array_map(fn (array $org) => [
                'name' => $org['name'],
                'count' => $org['count'],
                'share' => $org['share'],
            ], array_slice($panel['orgs'], 0, self::RANKING_MAX)),
            'suppliers' => $panel['suppliers'] === null ? null : array_map(fn (array $supplier) => array_filter([
                'name' => $supplier['name'],
                'count' => $supplier['count'],
                'value' => $panel['supplierValue'] ? $supplier['value'] : null,
                'share' => $supplier['share'],
            ], fn ($value) => $value !== null), array_slice($panel['suppliers'], 0, self::RANKING_MAX)),
        ];

        return ['data' => $data, 'rows' => count($data['kpis'])];
    }
}
