<?php

return [
    'nav' => 'Suporte',
    'title' => 'Chamados de suporte',
    'subtitle' => 'Algo não funcionou ou ficou com dúvida? Fale direto com o suporte por aqui.',
    'new' => 'Abrir chamado',
    'removed_user' => 'Usuário removido',
    'support_author' => 'Suporte',

    'status' => [
        'open' => 'Aguardando suporte',
        'answered' => 'Respondido',
        'closed' => 'Encerrado',
    ],

    'columns' => [
        'subject' => 'Assunto',
        'company' => 'Empresa',
        'requester' => 'Aberto por',
        'status' => 'Situação',
        'last_message' => 'Última mensagem',
    ],

    'new_reply' => 'Nova resposta',
    'count' => '{0} Nenhum chamado|{1} 1 chamado|[2,*] :count chamados',
    'empty_title' => 'Nenhum chamado ainda',
    'empty_text' => 'Quando precisar de ajuda, abra um chamado e acompanhe a resposta aqui.',

    'create' => [
        'title' => 'Abrir chamado',
        'subtitle' => 'Conte o que aconteceu. A resposta chega aqui e por e-mail.',
        'submit' => 'Enviar chamado',
    ],

    'fields' => [
        'subject' => 'Assunto',
        'subject_hint' => 'Um resumo curto. Exemplo: não consigo clicar no botão Salvar.',
        'body' => 'O que aconteceu?',
        'body_hint' => 'Diga o que você tentou fazer e o que apareceu na tela. Não envie senhas.',
        'page' => 'Em qual tela?',
        'page_hint' => 'Já vem preenchido com a tela em que você estava. Pode corrigir ou deixar em branco.',
        'message' => 'Mensagem',
        'browser' => 'Navegador',
        'opened_at' => 'Aberto em',
        'opened_by' => 'Aberto por',
    ],

    'show' => [
        'conversation' => 'Conversa',
        'details' => 'Dados do chamado',
        'reply' => 'Responder',
        'send' => 'Enviar mensagem',
        'close' => 'Encerrar chamado',
        'confirm_close' => 'Encerrar este chamado? Depois disso ele não recebe novas mensagens.',
        'closed' => 'Chamado encerrado em :date.',
        'closed_hint' => 'Se o problema voltar, abra um novo chamado.',
        'access_as' => 'Acessar como :name',
    ],

    'flash' => [
        'opened' => 'Chamado enviado. Você será avisado por e-mail quando o suporte responder.',
        'replied' => 'Mensagem enviada ao suporte.',
        'answered' => 'Resposta enviada ao cliente.',
        'closed' => 'Chamado encerrado.',
    ],

    'errors' => [
        'closed' => 'Este chamado já foi encerrado. Abra um novo chamado.',
    ],

    'admin' => [
        'subtitle' => 'Pedidos de ajuda de todas as empresas. Os que aguardam resposta aparecem primeiro.',
        'all_status' => 'Todas as situações',
        'empty_title' => 'Nenhum chamado por aqui',
        'empty_text' => 'Quando um cliente abrir um chamado, ele aparece nesta lista.',
    ],

    'mail' => [
        'received_subject' => 'Chamado de :company: :subject',
        'from' => ':requester (:company) escreveu para o suporte.',
        'about' => 'Assunto: :subject',
        'page' => 'Tela: :page',
        'greeting' => 'Olá, :name.',
        'answered_subject' => 'O suporte respondeu: :subject',
        'answered' => 'O suporte respondeu o seu chamado ":subject".',
        'open' => 'Ver e responder: :url',
    ],
];
