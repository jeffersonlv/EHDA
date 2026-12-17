<?php

return [
    'session_soon' => [
        'title' => 'Sessão de edital em breve',
        'body' => 'O edital :number começa em :when. Não esqueça de participar.',
    ],

    'optin' => [
        'title' => 'Avisos no navegador',
        'text' => 'Receba um aviso neste navegador quando a sessão de um edital da sua empresa estiver perto.',
        'enable' => 'Ativar avisos',
        'disable' => 'Desativar avisos',
        'enabled' => 'Avisos ativados neste navegador.',
        'disabled' => 'Avisos desativados neste navegador.',
        'denied' => 'O navegador bloqueou as notificações. Libere-as nas configurações do navegador para este site.',
        'unsupported' => 'Este navegador não oferece avisos no sistema. No iPhone, o aviso só funciona no iOS recente com o EHDA instalado na tela inicial.',
        'not_configured' => 'Os avisos ainda não estão configurados neste servidor.',
        'error' => 'Não foi possível ativar os avisos agora. Tente de novo.',
        'click_again' => 'Libere as notificações para este site (cadeado na barra de endereço) e clique em Ativar avisos de novo.',
        'dismissed' => 'O pedido de permissão foi fechado sem resposta. Clique em Ativar avisos de novo para tentar outra vez.',
        'test' => 'Enviar aviso de teste',
        'test_sent' => 'Aviso de teste enviado. Ele deve aparecer neste aparelho em alguns segundos.',
        'test_none' => 'Ative os avisos neste navegador antes de enviar um teste.',
        'test_failed' => 'O aviso de teste não foi entregue. Confira se o navegador permite notificações e tente de novo.',
    ],

    'test' => [
        'title' => 'Avisos do EHDA funcionando',
        'body' => 'Se você recebeu esta mensagem, os avisos de sessão deste navegador estão ativos.',
    ],
];
