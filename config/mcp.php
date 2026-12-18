<?php

/*
| Servidor MCP (A04c). Limites contra extração em massa (A04c §3 item 7).
*/
return [
    // Linhas por página em qualquer ferramenta de listagem (máximo 10, pedido do Jef).
    'page_max' => 10,

    // Chamadas por minuto e por 24 horas, por token.
    'calls_per_minute' => 60,
    'calls_per_day' => 500,

    // Validades oferecidas na criação do token, em dias. A padrão é a primeira da lista.
    'token_lifetimes_days' => [30, 90, 365],
    'token_default_days' => 90,

    // Versão do protocolo MCP que o servidor fala.
    'protocol_version' => '2025-06-18',
];
