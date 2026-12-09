<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;
use App\Services\Dashboard\DashboardData;

/**
 * Resumo do painel (A04c §2): os mesmos cartões e alertas da tela inicial. Cada módulo já é filtrado pelas
 * permissões de quem pede, dentro do DashboardData; esta ferramenta não cria regra própria.
 */
class DashboardSummaryTool extends BaseTool
{
    public function name(): string
    {
        return 'dashboard_summary';
    }

    public function description(): string
    {
        return 'Resumo do painel de hoje: sessões da semana, editais aguardando resultado, orçamentos parados, documentos vencendo e alertas. Mostra só o que o seu usuário pode ver.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $panel = app(DashboardData::class)->for($user);

        $cards = array_map(fn (array $card) => array_diff_key($card, ['href' => true]), $panel['cards']);
        $alerts = array_map(fn (array $alert) => array_diff_key($alert, ['href' => true, 'rank' => true]), $panel['alerts']);

        return [
            'data' => ['today' => $panel['today']->toDateString(), 'cards' => array_values($cards), 'alerts' => array_values($alerts)],
            'rows' => count($alerts) + count($cards),
        ];
    }
}
