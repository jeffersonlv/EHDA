<?php

return [
    'blocked' => 'Esta ação não está disponível durante o acesso de suporte.',

    'start' => [
        'button' => 'Acessar como',
        'confirm' => 'Acessar o sistema como :name? Você verá e fará tudo como esse usuário por até 60 minutos; o acesso fica registrado na auditoria.',
    ],

    'banner' => [
        'label' => 'Acesso de suporte',
        'title' => 'Acesso de suporte:',
        'as' => 'você está como :name (:company).',
        'expires' => 'Expira às :time.',
        'leave' => 'Sair do acesso',
    ],

    'errors' => [
        'nested' => 'Já existe um acesso de suporte em andamento.',
        'not_allowed' => 'Não é possível acessar como este usuário.',
        'company_suspended' => 'A empresa está suspensa: reative-a antes de acessar como um usuário dela.',
        'user_inactive' => 'O usuário está desativado: ative-o antes de acessar como ele.',
    ],

    'flash' => [
        'ended' => 'Acesso de suporte encerrado.',
        'expired' => 'O acesso de suporte expirou (60 minutos). Você voltou à administração da plataforma.',
        'target_inactive' => 'O usuário acessado não pode mais entrar. Você voltou à administração da plataforma.',
    ],
];
