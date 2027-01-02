<?php

/*
| Módulos adicionais contratados por empresa, ativados só pelo admin da plataforma (ADR-0024).
|
| price_monthly: valor de adicional (cobrança manual). included_plans: planos que já incluem o módulo,
| sem cobrança extra. Incluído no plano não significa ativado: a ativação é sempre explícita.
| requires: outros módulos adicionais que precisam estar ativos antes. Ativar ativa os pré-requisitos;
| desativar é bloqueado enquanto houver módulo dependente ativo.
*/

return [
    'modules' => [
        'public_notices' => [
            'label' => 'Licitações abertas (PNCP)',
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
    ],
];
