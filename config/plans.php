<?php

/*
| Planos do EHDA (A04a). Planos são dados, não `if` espalhado: a checagem passa por
| App\Support\Plans\PlanFeatures. Preços ficam fora daqui até o A04b (Stripe).
*/
return [
    'plans' => [
        'silver' => [
            'label' => 'Silver',
            'max_users' => 1,
            'upload' => false,
            'storage_mb' => 0,
            'digest' => 'none',
            'mcp' => false,
        ],
        'gold' => [
            'label' => 'Gold',
            'max_users' => 5,
            'upload' => true,
            'storage_mb' => 500,
            'digest' => 'weekly',
            'mcp' => false,
        ],
        'diamond' => [
            'label' => 'Diamond',
            'max_users' => 15,
            'upload' => true,
            'storage_mb' => 2048,
            'digest' => 'daily',
            'mcp' => false,
        ],
        'ia' => [
            'label' => 'IA',
            'max_users' => 15,
            'upload' => true,
            'storage_mb' => 2048,
            'digest' => 'daily',
            'mcp' => true,
        ],
    ],
];
