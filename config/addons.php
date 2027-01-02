<?php

/*
| Módulos que o admin da plataforma libera por empresa (ADR-0023, ADR-0027).
|
| price_monthly: valor de adicional (cobrança manual); null = sem preço à parte. included_plans: planos que já incluem o módulo,
| sem cobrança extra. Incluído no plano não significa ativado: a ativação é sempre explícita.
| requires: outros módulos adicionais que precisam estar ativos antes. Ativar ativa os pré-requisitos;
| desativar é bloqueado enquanto houver módulo dependente ativo.
| menu_label: nome curto no menu, quando bloqueado; omitido = label.
| default_on: sem linha no banco vale como ativo. Só para o que as empresas já usavam antes do ADR-0027; omitido = desativado.
| gates_permissions: a chave é um App\Enums\Module e, desativado, o módulo sai da permissão efetiva de todos os usuários da
| empresa (PermissionResolver). Policies, menu, painel e MCP já seguem essa regra, sem checagem extra nas rotas.
*/

return [
    'modules' => [
        'public_notices' => [
            'label' => 'Licitações abertas (PNCP)',
            'menu_label' => 'Licitações abertas',
            'price_monthly' => 39,
            'included_plans' => ['diamond', 'ia'],
            'requires' => [],
        ],
        'kanban' => [
            'label' => 'Kanban',
            'price_monthly' => 39,
            'included_plans' => ['diamond', 'ia'],
            'requires' => [],
            'gates_permissions' => true,
        ],
        'quotes' => [
            'label' => 'Orçamentos',
            'price_monthly' => null,
            'included_plans' => [],
            'requires' => [],
            'default_on' => true,
            'gates_permissions' => true,
        ],
        'calculator' => [
            'label' => 'Calculadora',
            'price_monthly' => null,
            'included_plans' => [],
            'requires' => [],
            'default_on' => true,
            'gates_permissions' => true,
        ],
        'post_sale' => [
            'label' => 'Resultado e pós-venda',
            'price_monthly' => null,
            'included_plans' => [],
            'requires' => [],
            'default_on' => true,
            'gates_permissions' => true,
        ],
        'documents' => [
            'label' => 'Documentações',
            'price_monthly' => null,
            'included_plans' => [],
            'requires' => [],
            'default_on' => true,
            'gates_permissions' => true,
        ],
    ],
];
