<?php

return [
    'area' => 'Administração da plataforma',

    'nav' => [
        'companies' => 'Empresas',
    ],

    'companies' => [
        'plan' => 'Plano',
        'all_plans' => 'Todos os planos',
        'title' => 'Empresas',
        'subtitle' => 'Empresas clientes do EHDA.',
        'name' => 'Empresa',
        'cnpj' => 'CNPJ',
        'users' => 'Usuários',
        'status' => 'Situação',
        'created_at' => 'Criada em',
        'empty_title' => 'Nenhuma empresa cadastrada',
        'empty_text' => 'Crie a primeira empresa pelo botão “Nova empresa”.',
        'empty_search' => 'Nenhuma empresa encontrada para este filtro.',
        'new' => 'Nova empresa',
        'search_placeholder' => 'Nome, razão social ou CNPJ',
        'all_status' => 'Todas as situações',
        'new_title' => 'Nova empresa',
        'edit_title' => 'Editar empresa',
        'in_company' => 'Empresa:',
        'tab_data' => 'Dados',
        'fields' => [
            'name' => 'Nome fantasia',
            'legal_name' => 'Razão social',
            'cnpj' => 'CNPJ',
            'admin_name' => 'Nome do primeiro usuário (Admin)',
            'admin_email' => 'E-mail do primeiro usuário (Admin)',
        ],
        'cnpj_locked' => 'O CNPJ identifica a empresa e não pode ser alterado depois de criada.',
        'admin_hint' => 'O sistema gera uma senha provisória para o Admin, mostrada uma única vez. Nenhum e-mail é enviado.',
        'save' => 'Salvar empresa',
        'create_save' => 'Criar empresa',
        'created_title' => 'Empresa criada',
        'admins_title' => 'Admins da empresa',
        'reissue' => 'Reemitir senha provisória',
        'confirm_reissue' => 'Reemitir a senha provisória de :name? As sessões abertas dele serão encerradas.',
        'suspend' => 'Suspender',
        'reactivate' => 'Reativar',
        'confirm_suspend' => 'Suspender :name? Todos os usuários perdem o acesso e as sessões abertas são encerradas.',
        'confirm_reactivate' => 'Reativar :name? Os usuários voltam a poder entrar.',
        'flash' => [
            'updated' => 'Empresa salva.',
            'suspended' => 'Empresa suspensa e sessões encerradas.',
            'reactivated' => 'Empresa reativada.',
        ],
        'count' => '{0} Nenhuma empresa|{1} 1 empresa|[2,*] :count empresas',
    ],

    'status' => [
        'active' => 'Ativa',
        'suspended' => 'Suspensa',
    ],
];
