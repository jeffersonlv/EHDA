<?php

return [
    'title' => 'Meu painel',
    'subtitle' => 'Período: :range',
    'nav' => 'Meu painel',

    'period' => [
        'label' => 'Período',
        'from' => 'De',
        'to' => 'Até',
        'apply' => 'Aplicar',
    ],

    'toolbar' => [
        'add' => 'Adicionar widget',
        'add_help' => 'Widgets que você ainda não tem no painel e pode ver pelas suas permissões.',
        'add_none' => 'Você já tem todos os widgets disponíveis no seu painel.',
        'templates' => 'Modelos prontos',
        'templates_help' => 'Troca o layout do seu painel por um modelo. O layout atual fica no histórico.',
        'template_apply' => 'Aplicar',
        'reset' => 'Restaurar layout padrão',
        'history' => 'Histórico de alterações',
        'history_help' => 'Volte a um layout anterior. A versão atual também fica guardada.',
        'history_empty' => 'Nenhuma alteração ainda.',
        'history_restore' => 'Restaurar',
        'hidden' => 'Widgets ocultos',
        'hidden_help' => 'Não aparecem no painel. Você pode mostrá-los de novo.',
        'show' => 'Mostrar',
    ],

    'card' => [
        'menu' => 'Ações do widget',
        'width' => 'Largura',
        'width_third' => '1/3',
        'width_half' => '1/2',
        'width_full' => 'Total',
        'move_up' => 'Subir',
        'move_down' => 'Descer',
        'hide' => 'Ocultar',
        'remove' => 'Remover',
        'export' => 'Exportar CSV',
        'drag' => 'Arraste para reordenar',
        'failed' => 'Não foi possível carregar este widget agora. Os outros seguem normais.',
        'empty' => 'Sem dados neste período.',
        'not_applicable' => 'Este widget não usa o filtro de período.',
        'refresh' => 'Atualizar agora',
        'auto_refresh' => 'Atualização automática a cada 5 minutos.',
    ],

    'hint_alerts' => 'Você vê só os alertas dos módulos que pode acessar.',

    'csv' => [
        'label' => 'Indicador',
        'value' => 'Valor',
        'detail' => 'Detalhe',
    ],

    'flash' => [
        'added' => 'Widget adicionado ao seu painel.',
        'already_visible' => 'Esse widget já está no seu painel.',
        'updated' => 'Widget atualizado.',
        'removed' => 'Widget removido do seu painel.',
        'reordered' => 'Ordem salva.',
        'template' => 'Modelo ":name" aplicado ao seu painel.',
        'reset' => 'Layout padrão restaurado.',
        'restored' => 'Layout anterior restaurado.',
    ],
];
