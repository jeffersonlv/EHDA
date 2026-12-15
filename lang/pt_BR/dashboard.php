<?php

return [
    'subtitle_attention' => 'O que precisa da sua atenção',
    'see' => 'Ver',
    'see_all' => 'Ver tudo',
    'item_n' => 'item :number',
    'month_filter' => 'Mês dos empenhos',
    'month_current' => 'Mês atual',

    'cards' => [
        'sessions' => 'Sessões nos próximos 7 dias',
        'sessions_next' => 'Próxima: :date às :time',
        'sessions_none' => 'Nenhuma sessão agendada',
        'pending' => 'Aguardando resultado',
        'pending_hint' => 'Sessões já ocorridas sem resultado',
        'quotes' => 'Orçamentos sem resposta',
        'quotes_stale' => '{1} :count há mais de :days dias|[2,*] :count há mais de :days dias',
        'quotes_ok' => 'Nenhum esperando há muito tempo',
        'documents' => 'Documentações (vencidas ou em :days dias)',
        'documents_expired' => '{1} :count já vencida|[2,*] :count já vencidas',
        'documents_ok' => 'Nenhuma vencida',
        'commitments' => 'Empenhos do mês',
        'commitments_none' => 'Nenhum empenho neste mês',
        'purchases' => 'Entregas atrasadas',
        'purchases_late' => '{0} atrasadas|{1} atrasada|[2,*] atrasadas',
        'purchases_upcoming' => '{1} :count prevista nos próximos :days dias|[2,*] :count previstas nos próximos :days dias',
        'purchases_none' => 'Nenhuma entrega prevista na semana',
        'latest' => 'Mais recentes',
        'most_late' => 'Mais atrasadas',
    ],

    'when' => [
        'today' => 'hoje',
        'days_ago' => '{1} há :count dia|[2,*] há :count dias',
        'waiting_days' => '{1} aguardando há :count dia|[2,*] aguardando há :count dias',
    ],

    'attention' => [
        'title' => 'Atenção',
        'hint' => 'Do mais urgente para o menos urgente.',
        'empty' => 'Nada precisa da sua atenção agora.',
        'columns' => ['item' => 'O que', 'detail' => 'Detalhe', 'tag' => 'Tipo'],
    ],

    'alerts' => [
        'pending' => ['tag' => 'Resultado', 'title' => ':number aguarda o resultado'],
        'session' => ['tag' => 'Sessão', 'title' => ':number tem sessão em breve', 'at' => ':date às :time'],
        'quote' => ['tag' => 'Orçamento', 'title' => 'Orçamento :code sem resposta'],
        'document' => ['tag' => 'Documento', 'expired' => 'Venceu em :date', 'expiring' => 'Vence em :date', 'today' => 'Vence hoje'],
        'purchase' => ['tag' => 'Entrega', 'late' => 'Entrega atrasada: :number, item :item', 'upcoming' => 'Entrega prevista: :number, item :item', 'today' => 'Entrega hoje: :number, item :item', 'due' => 'Prevista para :date'],
    ],
];
