<?php

return [
    'title' => 'Documentações',
    'subtitle' => 'Documentos gerais podem ser vinculados a vários editais. O alerta aparece :days dias antes do vencimento.',
    'new' => 'Novo documento',
    'new_title' => 'Novo documento',
    'edit_title' => 'Editar documento',
    'view_title' => 'Documento',
    'tab_general' => 'Gerais da empresa (:count)',
    'count' => '{0} Nenhum documento geral|{1} 1 documento geral|[2,*] :count documentos gerais',
    'search_placeholder' => 'Nome do documento ou do arquivo',
    'all' => 'Todas',
    'all_types' => 'Todos',
    'expiring_filter' => 'Vencendo (:days dias)',
    'alert' => ':expired e :expiring.',
    'alert_expired' => '{0} nenhum documento vencido|{1} 1 documento vencido|[2,*] :count documentos vencidos',
    'alert_expiring' => '{0} nenhum vencendo|{1} 1 vencendo|[2,*] :count vencendo',
    'empty_title' => 'Nenhum documento cadastrado',
    'empty_text' => 'Envie certidões, contrato social, balanço e atestados em PDF para usar nos editais.',
    'empty_search' => 'Nenhum documento encontrado com estes filtros.',
    'indefinite' => 'Indeterminada',
    'replace' => 'Substituir',
    'replace_file' => 'Substituir arquivo',
    'current_file' => 'Arquivo atual',
    'download' => 'Baixar :name',
    'save' => 'Salvar documento',
    'confirm_delete' => 'Excluir o documento :name e o arquivo? Esta ação não pode ser desfeita.',

    'fields' => [
        'name' => 'Documento',
        'name_label' => 'Nome do documento',
        'type' => 'Tipo',
        'file' => 'Arquivo',
        'file_label' => 'Arquivo PDF',
        'file_hint' => 'Somente PDF, até 10 MB.',
        'file_replace_hint' => 'Envie um novo PDF só se quiser trocar o arquivo (até 10 MB).',
        'valid_until' => 'Validade',
        'valid_until_hint' => 'Deixe em branco para validade indeterminada.',
        'status' => 'Situação',
    ],

    'types' => [
        'tax_certificate' => 'Certidão fiscal/trabalhista',
        'legal' => 'Contrato social e atos',
        'financial' => 'Balanço e demonstrações',
        'technical' => 'Atestado de capacidade técnica',
        'license' => 'Alvará/licença',
        'other' => 'Outro',
    ],

    'status' => [
        'valid' => 'Válido',
        'expiring' => 'Vencendo',
        'expired' => 'Vencido',
        'expires_today' => 'Vence hoje',
        'expires_in' => '{1} Vence em 1 dia|[2,*] Vence em :days dias',
    ],

    'export' => [
        'name' => 'Documento',
        'type' => 'Tipo',
        'file' => 'Arquivo',
        'valid_until' => 'Validade',
        'status' => 'Situação',
    ],

    'flash' => [
        'created' => 'Documento cadastrado.',
        'updated' => 'Documento atualizado.',
        'deleted' => 'Documento excluído.',
    ],
];
