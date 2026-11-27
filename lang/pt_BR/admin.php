<?php

return [
    'area' => 'Administração da plataforma',

    'nav' => [
        'companies' => 'Empresas',
    ],

    'companies' => [
        'title' => 'Empresas',
        'subtitle' => 'Empresas clientes do EHDA. Para criar uma empresa, use o comando ehda:create-company.',
        'name' => 'Empresa',
        'cnpj' => 'CNPJ',
        'users' => 'Usuários',
        'status' => 'Situação',
        'created_at' => 'Criada em',
        'empty_title' => 'Nenhuma empresa cadastrada',
        'empty_text' => 'Crie a primeira com php artisan ehda:create-company.',
        'count' => '{0} Nenhuma empresa|{1} 1 empresa|[2,*] :count empresas',
    ],

    'status' => [
        'active' => 'Ativa',
        'suspended' => 'Suspensa',
    ],
];
