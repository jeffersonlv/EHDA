<?php

return [
    'modules' => [
        'tenders' => 'Editais',
        'post_sale' => 'Resultado e pós-venda',
        'public_bodies' => 'Órgãos públicos',
        'suppliers' => 'Fornecedores',
        'products' => 'Produtos e segmentos',
        'quotes' => 'Orçamentos',
        'calculator' => 'Calculadora',
        'documents' => 'Documentações',
        'financials' => 'Margens e valores financeiros',
        'public_notices' => 'Licitações abertas (PNCP)',
        'kanban' => 'Kanban',
    ],

    'actions' => [
        'view' => 'Ver',
        'create' => 'Criar',
        'update' => 'Editar',
        'delete' => 'Excluir',
        'export' => 'Exportar',
    ],

    'default_roles' => [
        'admin' => [
            'name' => 'Admin',
            'description' => 'Acesso total. Único perfil que gerencia perfis, usuários e permissões.',
        ],
        'manager' => [
            'name' => 'Gestor',
            'description' => 'Todos os módulos, inclusive margens e valores financeiros.',
        ],
        'operator' => [
            'name' => 'Operador',
            'description' => 'Ver, criar e editar nos módulos do dia a dia, sem excluir, exportar ou ver margens.',
        ],
    ],

    'errors' => [
        'forbidden' => 'Você não tem permissão para esta ação.',
        'system_admin_read_only' => 'O perfil Admin do sistema não pode ser editado nem excluído.',
        'duplicated_system_admin' => 'A empresa já tem o perfil Admin do sistema.',
        'system_key_read_only' => 'A identificação de perfil padrão não pode ser alterada.',
        'role_in_use' => 'Este perfil tem usuários. Mude o perfil deles antes de excluir.',
        'last_admin' => 'A empresa precisa de ao menos um usuário Admin ativo.',
    ],
];
