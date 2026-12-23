<?php

return [
    'title' => 'Conectar IA ao EHDA',
    'subtitle' => 'Autorizar :client a usar o EHDA',
    'consent_title' => 'Permitir que :client acesse os dados da sua empresa?',
    'company' => 'Empresa',
    'redirect_host' => 'Retorno para',
    'access' => 'Acesso',
    'access_read' => 'Somente leitura (editais, pós-venda, calculadora), com as permissões do seu usuário.',
    'allow_write' => 'Permitir também alterar dados (a IA mostra uma prévia e só grava depois da sua confirmação).',
    'approve' => 'Permitir',
    'deny' => 'Negar',
    'no_plan' => 'Sua empresa não tem o plano IA, ou você não é Admin. Nada pode ser autorizado agora.',
    'revoke_hint' => 'Você pode revogar esta conexão a qualquer momento em Configurações > Conectar minha IA.',
    'redirect' => [
        'title' => 'Voltando para o cliente',
        'message' => 'Voltando para o app que pediu a conexão.',
        'continue' => 'Continuar',
    ],
    'errors' => [
        'bad_client' => 'Este pedido de conexão não é válido. Gere a conexão de novo pela sua IA.',
    ],
];
