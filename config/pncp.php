<?php

/*
| Coletor do PNCP (ADR-0023). Só lê a API pública e grava na conexão "pncp".
| A interface nunca chama a API durante uma requisição do usuário (D10).
*/
return [
    // Desligado por padrão: a coleta só roda depois de liberada no ambiente.
    'enabled' => (bool) env('PNCP_SYNC_ENABLED', false),
    'collect_files' => (bool) env('PNCP_COLLECT_FILES', false),

    'base_url' => 'https://pncp.gov.br',

    // Preço (D3): R$ 39/mês em Silver e Gold; incluído em Diamond e IA. Cobrança manual (D4).

    // Modalidades coletadas (D7): 4, 5 (concorrência), 6, 7 (pregão), 8 (dispensa com disputa).
    'modalidades' => [4, 5, 6, 7, 8],

    // Dispensa (8) só com este modo de disputa ("Dispensa Com Disputa", confirmado na API).
    'dispensa_modo_disputa' => 4,

    // Situações que tiram a licitação da busca (revogada, anulada, suspensa, encerrada).
    'situacoes_invalidas' => ['revogada', 'anulada', 'suspensa', 'encerrada'],

    'http' => [
        'timeout_seconds' => 20,
        'connect_timeout_seconds' => 10,
        'min_interval_seconds' => (int) env('PNCP_MIN_INTERVAL_SECONDS', 5),
        'page_size' => 50,
    ],

    // Itens por chamada. Acima de 50 para que a maioria das licitações caiba em uma chamada só.
    'items_page_size' => (int) env('PNCP_ITEMS_PAGE_SIZE', 500),

    // Espera após 429 ou 5xx, em minutos: 2, 5, 15 e depois 30.
    'backoff_minutes' => [2, 5, 15, 30],

    // Limite de cada execução do comando (cron a cada minuto).
    'run_seconds' => 50,

    // Trava expira sozinha se o processo morrer.
    'lock_seconds' => 120,

    // Atualização das listas a cada 2 horas; relê desde o dia anterior.
    'update_every_minutes' => 120,
    'update_overlap_days' => 1,

    // Limpeza: licitações encerradas há mais de N dias.
    'retention_days_after_close' => 30,

    // Limite de espaço no banco pncp (plano compartilhado de 3 GB). Alerta em 90%, para a coleta em 2,9 GB.
    'space_limit_mb' => (int) env('PNCP_SPACE_LIMIT_MB', 2900),
    'space_alert_percent' => 90,
];
