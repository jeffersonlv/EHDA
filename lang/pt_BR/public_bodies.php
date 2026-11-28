<?php

return [
    'title' => 'Órgãos públicos',
    'new' => 'Novo órgão',
    'new_title' => 'Novo órgão público',
    'edit_title' => 'Editar órgão público',
    'view_title' => 'Órgão público',
    'count' => '{0} Nenhum órgão|{1} 1 órgão|[2,*] :count órgãos',
    'search_placeholder' => 'Nome, unidade compradora ou UASG',
    'help_uasg' => 'Um mesmo órgão pode ter várias unidades compradoras; cadastre uma linha por UASG.',
    'empty_title' => 'Nenhum órgão cadastrado',
    'empty_text' => 'Cadastre os órgãos públicos com que sua empresa negocia, um por UASG.',
    'empty_search' => 'Nenhum órgão encontrado para esta busca.',
    'save' => 'Salvar órgão',
    'confirm_delete' => 'Excluir o órgão :name? Esta ação não pode ser desfeita.',

    'fields' => [
        'name' => 'Órgão',
        'name_label' => 'Nome do órgão',
        'buying_unit' => 'Unidade compradora',
        'uasg' => 'UASG',
    ],

    'flash' => [
        'created' => 'Órgão cadastrado.',
        'updated' => 'Órgão atualizado.',
        'deleted' => 'Órgão excluído.',
    ],

    'validation' => [
        'uasg_digits' => 'A UASG deve ter 6 dígitos.',
        'uasg_unique' => 'Já existe um órgão com esta UASG na sua empresa.',
    ],
];
