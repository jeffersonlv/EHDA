<?php

return [
    'title' => 'Fornecedores',
    'new' => 'Novo fornecedor',
    'new_title' => 'Novo fornecedor',
    'count' => '{0} Nenhum fornecedor|{1} 1 fornecedor|[2,*] :count fornecedores',
    'search_placeholder' => 'Nome, razão social ou CNPJ',
    'all_segments' => 'Todos',
    'any_product' => 'Qualquer produto',
    'empty_title' => 'Nenhum fornecedor cadastrado',
    'empty_text' => 'Cadastre os fornecedores e seus contatos para pedir orçamentos.',
    'empty_search' => 'Nenhum fornecedor encontrado com estes filtros.',
    'no_primary_contact' => 'Sem contato principal',
    'registered_at' => 'Cadastrado em :date',
    'save' => 'Salvar alterações',
    'save_new' => 'Salvar fornecedor',
    'confirm_delete' => 'Excluir o fornecedor :name? Contatos e vínculos com produtos também serão removidos.',
    'read_only' => 'Você pode ver este fornecedor, mas não tem permissão para editar.',

    'status' => [
        'active' => 'Ativo',
        'inactive' => 'Inativo',
    ],

    'fields' => [
        'supplier' => 'Fornecedor',
        'name' => 'Nome fantasia',
        'legal_name' => 'Razão social',
        'cnpj' => 'CNPJ',
        'cnpj_hint' => 'Com ou sem máscara; aceita o CNPJ alfanumérico.',
        'segments' => 'Segmentos',
        'segment' => 'Segmento',
        'product' => 'Produto ofertado',
        'primary_contact' => 'Contato principal',
        'active' => 'Fornecedor ativo',
        'active_hint' => 'Fornecedor inativo continua no histórico, mas sai das novas solicitações.',
    ],

    'sections' => [
        'company' => 'Dados da empresa',
        'contacts' => 'Contatos (:count)',
        'products' => 'Segmentos e produtos ofertados (:count)',
    ],

    'contacts' => [
        'primary' => 'Principal',
        'make_primary' => 'Tornar principal',
        'name' => 'Nome',
        'phone' => 'Telefone',
        'mobile' => 'Celular / WhatsApp',
        'email' => 'E-mail',
        'add' => 'Adicionar contato',
        'remove' => 'Remover contato',
        'help' => 'Informe ao menos um meio de contato por pessoa. O contato principal aparece nas listas e na solicitação de orçamento.',
        'empty' => 'Nenhum contato cadastrado.',
    ],

    'products' => [
        'segments' => 'Segmentos atendidos',
        'segments_hint' => 'Calculados a partir dos produtos vinculados.',
        'no_segments' => 'Nenhum segmento (vincule produtos).',
        'product' => 'Produto / serviço',
        'segment' => 'Segmento',
        'type' => 'Tipo',
        'link' => 'Vincular produto',
        'select' => 'Escolha um produto',
        'remove' => 'Remover :name',
        'empty' => 'Nenhum produto vinculado.',
    ],

    'catalog' => [
        'title' => 'Catálogo (:count)',
        'help' => 'Materiais que o fornecedor oferece: arquivos (PDF, imagens, TXT, Word ou Excel) ou links externos. Cada item mostra quando foi inserido.',
        'empty' => 'Nenhum item no catálogo.',
        'kind' => [
            'file' => 'Arquivo',
            'link' => 'Link',
        ],
        'fields' => [
            'file' => 'Arquivo',
            'url' => 'Link externo',
            'name' => 'Nome (opcional)',
            'name_hint' => 'Se ficar vazio, usa o nome do arquivo ou o endereço do link.',
            'description' => 'Descrição (opcional)',
            'source_hint' => 'Envie um arquivo ou informe um link. Use apenas um dos dois.',
        ],
        'add' => 'Adicionar ao catálogo',
        'remove' => 'Remover :name',
        'confirm_delete' => 'Remover :name do catálogo? Se for arquivo, ele também será apagado.',
        'added_at' => 'inserido em :date — :ago',
        'today' => 'hoje',
        'days_ago' => '{1} há 1 dia|[2,*] há :count dias',
        'flash' => [
            'created' => 'Item adicionado ao catálogo.',
            'deleted' => 'Item removido do catálogo.',
        ],
        'errors' => [
            'one_source' => 'Envie um arquivo ou um link, não os dois.',
            'source_required' => 'Envie um arquivo ou informe um link.',
            'url' => 'Informe um link válido começando com http:// ou https://.',
        ],
    ],

    'export' => [
        'name' => 'Nome fantasia',
        'legal_name' => 'Razão social',
        'cnpj' => 'CNPJ',
        'segments' => 'Segmentos',
        'primary_contact' => 'Contato principal',
        'phone' => 'Telefone',
        'mobile' => 'Celular/WhatsApp',
        'email' => 'E-mail',
        'products' => 'Produtos vinculados',
        'status' => 'Situação',
    ],

    'flash' => [
        'created' => 'Fornecedor cadastrado.',
        'updated' => 'Fornecedor atualizado.',
        'deleted' => 'Fornecedor excluído.',
    ],

    'validation' => [
        'contact_means' => 'Informe ao menos um meio de contato.',
        'primary_contact' => 'Escolha um contato principal da lista.',
    ],
];
