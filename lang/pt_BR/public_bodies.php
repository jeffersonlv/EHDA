<?php

return [
    'title' => 'Órgãos públicos',
    'new' => 'Novo órgão',
    'new_title' => 'Novo órgão público',
    'edit_title' => 'Editar órgão público',
    'view_title' => 'Órgão público',
    'count' => '{0} Nenhum órgão|{1} 1 órgão|[2,*] :count órgãos',
    'search_placeholder' => 'Nome do órgão',
    'empty_title' => 'Nenhum órgão cadastrado',
    'empty_text' => 'Cadastre os órgãos públicos com que sua empresa negocia.',
    'empty_search' => 'Nenhum órgão encontrado para esta busca.',
    'save' => 'Salvar órgão',
    'confirm_delete' => 'Excluir o órgão :name? Esta ação não pode ser desfeita.',
    'complementary' => 'Dados complementares',
    'complementary_hint' => 'Opcionais. Podem ser preenchidos depois.',
    'cnpj_hint' => 'Somente números ou no formato 00.000.000/0000-00.',

    'fields' => [
        'name' => 'Órgão',
        'name_label' => 'Nome do órgão',
        'cnpj' => 'CNPJ',
        'sphere' => 'Esfera',
        'power' => 'Poder',
        'state' => 'UF',
        'city' => 'Cidade',
        'address' => 'Endereço',
        'phone' => 'Telefone',
        'email' => 'E-mail',
        'responsible_name' => 'Responsável',
        'responsible_contact' => 'Contato do responsável',
        'purchase_portal' => 'Site ou portal de compras',
        'notes' => 'Observações',
    ],

    'options' => [
        'sphere' => [
            'federal' => 'Federal',
            'estadual' => 'Estadual',
            'municipal' => 'Municipal',
        ],
        'power' => [
            'executivo' => 'Executivo',
            'legislativo' => 'Legislativo',
            'judiciario' => 'Judiciário',
        ],
    ],

    'filters' => [
        'sphere' => 'Esfera',
        'state' => 'UF',
        'all_spheres' => 'Todas as esferas',
        'all_states' => 'Todas as UFs',
    ],

    'warnings' => [
        'cnpj_invalid' => 'O CNPJ informado tem dígito verificador inválido. Salvo mesmo assim; confira.',
        'cnpj_duplicate' => 'Já existe um órgão cadastrado com este CNPJ (:name). Salvo mesmo assim.',
    ],

    'flash' => [
        'created' => 'Órgão cadastrado.',
        'updated' => 'Órgão atualizado.',
        'deleted' => 'Órgão excluído.',
    ],

];
