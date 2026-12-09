<?php

return [
    'upload_blocked' => 'Anexos e arquivos estão disponíveis a partir do plano Gold. Peça ao administrador da empresa para assinar um plano pago e liberar o envio.',
    'users_limit' => 'O plano :plan permite até :max usuários ativos. Desative um usuário ou fale com o administrador da empresa sobre o plano.',
    'unknown' => 'Escolha um plano válido.',
    'stripe_managed' => 'Esta empresa assina pelo Stripe. O plano é definido pela assinatura.',
    'raise_only' => 'Só é possível subir o plano. Para diminuir, a empresa precisa de uma decisão caso a caso.',
    'fields' => ['plan' => 'Plano'],
    'exports_blocked' => 'Exportações estão indisponíveis enquanto o plano está vencido ou com pagamento em atraso. Regularize com o administrador da plataforma.',
    'same_plan' => 'Para renovar o mesmo plano, informe a nova data de vencimento. Para subir, escolha um plano maior.',
    'admin' => [
        'title' => 'Plano da empresa',
        'current' => 'Plano atual: :plan.',
        'ends_on' => 'Vence em :date. Depois de 10 dias sem renovação, a empresa é suspensa.',
        'ends_on_label' => 'Vencimento (opcional)',
        'ends_on_hint' => 'Sem data, o plano manual não vence sozinho. Renovar o mesmo plano exige uma data nova.',
        'save' => 'Salvar plano',
    ],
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
