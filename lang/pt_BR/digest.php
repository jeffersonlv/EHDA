<?php

return [
    'types' => [
        'sessions' => 'Sessões nos próximos 7 dias',
        'pending' => 'Editais aguardando resultado',
        'quotes' => 'Orçamentos sem resposta',
        'documents' => 'Documentações vencendo ou vencidas',
        'deliveries' => 'Entregas atrasadas ou previstas',
    ],

    'mail' => [
        'subject' => 'Resumo diário de :date',
        'greeting' => 'Olá, :name.',
        'intro' => 'Estes são os alertas de hoje (:date), os mesmos que aparecem no painel:',
        'summary' => 'Resumo',
        'attention' => 'Atenção',
        'open' => 'Abrir no sistema',
        'why' => 'Você recebe este resumo por e-mail porque ele está ligado na sua conta. Ele traz só o que o seu perfil pode ver e nunca inclui custos, frete, tributos nem margens.',
        'unsubscribe' => 'Deixar de receber este resumo',
        'preferences' => 'Escolher os alertas',
    ],

    'test' => [
        'subject' => ':app — teste de e-mail',
        'body' => 'Esta é uma mensagem de teste enviada pelo comando ehda:mail-test. Se você a recebeu, o envio de e-mail do :app está funcionando.',
    ],

    'preferences' => [
        'title' => 'Alertas por e-mail',
        'text' => 'Todo dia, no início da manhã (horário da sua empresa), você pode receber um resumo com o que precisa da sua atenção. Só aparece o que o seu perfil pode ver; custos, frete, tributos e margens nunca vão por e-mail.',
        'enabled' => 'Receber o resumo diário por e-mail',
        'enabled_hint' => 'Enviado para :email. Se não houver nada a avisar, nenhum e-mail é enviado.',
        'types' => 'Quais alertas incluir',
        'none_visible' => 'O seu perfil não tem acesso a módulos com alertas, então não há o que receber por e-mail.',
        'save' => 'Salvar',
        'saved' => 'Preferências de alertas salvas.',
    ],

    'confirm' => [
        'title' => 'Deixar de receber o resumo diário?',
        'text' => 'Confirme para desligar o resumo diário por e-mail desta conta. Você pode ligar de novo em "Alertas por e-mail", no menu da sua conta.',
        'button' => 'Confirmar',
        'cancel' => 'Manter o resumo e ir para o sistema',
    ],

    'unsubscribed' => [
        'title' => 'Resumo diário desligado',
        'text' => 'Você não vai mais receber o resumo diário por e-mail. Para voltar a receber, entre no sistema e use "Alertas por e-mail" no menu da sua conta.',
        'login' => 'Ir para o sistema',
    ],
];
