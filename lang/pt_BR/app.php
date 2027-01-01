<?php

return [
    'name' => 'EHDA',

    'nav' => [
        'dashboard' => 'Dashboard',
        'dashboard_short' => 'Início',
        'tenders' => 'Editais',
        'public_bodies' => 'Órgãos públicos',
        'suppliers' => 'Fornecedores',
        'products' => 'Produtos e segmentos',
        'quotes' => 'Orçamentos',
        'calculator' => 'Calculadora',
        'documents' => 'Documentações',
        'documents_short' => 'Documentos',
        'settings' => 'Configurações',
        'menu' => 'Menu',
        'main_menu' => 'Menu principal',
        'main_navigation' => 'Navegação principal',
        'open_menu' => 'Abrir menu',
        'close_menu' => 'Fechar menu',
        'skip' => 'Pular para o conteúdo',
        'logout' => 'Sair',
        'my_password' => 'Minha senha',
        'my_alerts' => 'Alertas por e-mail',
        'account' => 'Conta de :name',
        'account_menu' => 'Menu da conta',
    ],

    'theme' => [
        'label' => 'Tema',
        'system' => 'Sistema',
        'light' => 'Claro',
        'dark' => 'Escuro',
    ],

    'layout' => [
        'company' => 'Empresa',
        'copyright' => '© :year EHDA',
    ],

    'roles' => [
        'platform_admin' => 'Administrador da plataforma',
    ],

    'auth' => [
        'login_title' => 'Entrar',
        'login_hint' => 'Use o e-mail cadastrado pela sua empresa.',
        'login_button' => 'Entrar',
        'email' => 'E-mail',
        'password' => 'Senha',
        'password_confirmation' => 'Confirme a nova senha',
        'required' => 'obrigatório',
        'remember' => 'Manter conectado',
        'forgot' => 'Esqueci minha senha',
        'no_access' => 'Não tem acesso? Peça ao administrador da sua empresa para enviar um convite.',
        'brand_headline' => 'Licitações, orçamentos e pós-venda em um só lugar.',
        'brand_text' => 'Acompanhe editais até o resultado, cote com fornecedores, simule a margem e registre empenho, compra e nota fiscal.',
        'show_password' => 'Mostrar',
        'hide_password' => 'Ocultar',
        'forgot_title' => 'Redefinir senha',
        'forgot_text' => 'Informe o e-mail cadastrado. Se ele existir, enviaremos um link para criar uma nova senha.',
        'forgot_button' => 'Enviar link',
        'back_to_login' => 'Voltar para o login',
        'reset_title' => 'Criar nova senha',
        'reset_text' => 'Escolha uma senha nova para entrar no EHDA.',
        'reset_button' => 'Salvar nova senha',
        'password_hint' => 'Mínimo de 10 caracteres, com letras maiúsculas e minúsculas, números e símbolos.',
    ],

    'dashboard' => [
        'title' => 'Dashboard',
        'empty_title' => 'Tudo pronto para começar',
        'empty_text' => 'Os indicadores de editais, orçamentos, documentos e margens aparecem aqui conforme os módulos forem liberados.',
    ],

    'picker' => [
        'empty' => 'Nenhum resultado',
        'more' => 'Há mais :count opções: digite para refinar a busca.',
    ],

    'actions' => [
        'edit' => 'Editar',
        'view' => 'Ver',
        'delete' => 'Excluir',
        'export' => 'Exportar',
        'cancel' => 'Cancelar',
        'confirm' => 'Confirmar',
        'close' => 'Fechar',
        'save' => 'Salvar',
        'search' => 'Buscar',
        'filter' => 'Filtrar',
        'clear' => 'Limpar filtros',
        'add' => 'Adicionar',
        'remove' => 'Remover',
        'back' => 'Voltar',
        'row_actions' => 'Ações',
    ],

    'common' => [
        'required_hint' => 'Campos com * são obrigatórios.',
        'read_only' => 'Você pode ver este registro, mas não tem permissão para editar.',
        'none' => '—',
    ],

    'formats' => [
        // Carbon::translatedFormat: "terça-feira, 24 de novembro de 2026".
        'long_date' => 'l, j \d\e F \d\e Y',
        'date' => 'd/m/Y',
        'datetime' => 'd/m/Y H:i',
    ],

    'pagination' => [
        'label' => 'Paginação',
        'previous' => 'Anterior',
        'next' => 'Próxima',
        'page' => 'Página :current de :last',
    ],

    'trash' => [
        'deleted' => ':name foi apagado.',
        'restored' => ':name foi restaurado.',
        'undo' => 'Desfazer',
        'expired' => 'Não é mais possível desfazer: o prazo terminou. Cadastre de novo, se precisar.',
        'not_trashed' => 'Este cadastro já não está apagado.',
    ],
    'ux' => [
        'notifications' => 'Avisos',
        'density_compact' => 'Linhas compactas',
        'unread_count' => '{0} Nenhum aviso não lido|{1} :count aviso não lido|[2,*] :count avisos não lidos',
        'mark_read' => 'Marcar como lido',
        'mark_unread' => 'Marcar como não lido',
        'read' => 'Lido',
        'marked_read' => ':count aviso(s) marcado(s) como lido(s).',
        'marked_unread' => ':count aviso(s) marcado(s) como não lido(s).',
        'notification_kind' => 'Tipo de aviso',
        'all_kinds' => 'Todos os tipos',
        'kinds' => [
            'pending' => 'Editais pendentes de resultado',
            'session' => 'Sessões de editais',
            'quote' => 'Orçamentos sem resposta',
            'document' => 'Documentos',
            'purchase' => 'Entregas atrasadas ou próximas',
        ],
        'breadcrumbs' => 'Você está em',
        'busy' => 'Salvando…',
        'inline_error' => 'Não foi possível enviar agora. Confira a conexão e tente de novo; o que você digitou foi mantido.',
        'draft_restored' => 'Recuperamos o que você tinha digitado. Confira e salve de novo.',
        'login_again' => 'Entrar de novo',
        'session_expired' => 'Sua sessão expirou. Entre de novo para continuar.',
    ],
    'errors' => [
        'home' => 'Voltar ao início',
        '401' => 'Não autorizado',
        '403' => 'Acesso negado',
        '404' => 'Página não encontrada',
        '419' => 'Página expirada. Sua sessão terminou por segurança: entre de novo para continuar.',
        '405' => 'Ação não permitida nesta página.',
        '4xx' => 'Não foi possível concluir a solicitação.',
        '5xx' => 'Não foi possível concluir agora. Tente de novo em instantes.',
        '429' => 'Muitas tentativas. Aguarde um pouco.',
        '500' => 'Não foi possível concluir agora. Tente de novo em instantes.',
        '503' => 'Em manutenção. Volte em instantes.',
    ],

    'inactive_session' => 'Sua sessão foi encerrada. Se precisar de acesso, fale com o administrador da sua empresa.',
];
