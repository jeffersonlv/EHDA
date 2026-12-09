<?php

return [
    'upload_blocked' => 'O plano atual não permite enviar arquivos. Para enviar, fale com o administrador da empresa sobre o plano.',
    'users_limit' => 'O plano :plan permite até :max usuários ativos. Desative um usuário ou fale com o administrador da empresa sobre o plano.',
    'unknown' => 'Escolha um plano válido.',
    'stripe_managed' => 'Esta empresa assina pelo Stripe. O plano é definido pela assinatura.',
    'raise_only' => 'Só é possível subir o plano. Para diminuir, a empresa precisa de uma decisão caso a caso.',
    'fields' => ['plan' => 'Plano'],
    'nav' => [
        'connect_ia' => 'Conectar IA',
        'connect_ia_hint' => 'Conecte a sua IA ao EHDA por MCP. Disponível no plano IA.',
    ],
    'screen' => [
        'title' => 'Plano',
        'plan_is' => 'Plano atual: :plan.',
        'users' => 'Usuários ativos',
        'users_value' => ':used de :max',
        'storage' => 'Arquivos',
        'no_upload' => 'Não disponível neste plano',
        'digest' => [
            'none' => 'Alertas por e-mail não estão disponíveis neste plano.',
            'weekly' => 'Resumo semanal por e-mail, às segundas.',
            'daily' => 'Resumo diário por e-mail.',
        ],
        'ia_locked' => 'Conectar IA (MCP): disponível no plano IA.',
    ],
    'flash' => ['raised' => 'Plano atualizado e registrado na auditoria.'],
];
