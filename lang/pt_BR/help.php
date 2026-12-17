<?php

// Ajuda de cada tela (ícone "i" ao lado do título). "about" e "can_do" valem para todos os planos;
// "prompts" (dicas de prompt para a IA) aparecem só para empresas com o plano de IA (MCP).
return [
    'button' => 'Sobre esta tela',
    'close' => 'Fechar',
    'copy' => 'Copiar',
    'copied' => 'Copiado!',
    'can_do_title' => 'O que você pode fazer aqui',
    'prompts_title' => 'Dicas de prompt para a IA',
    'prompts_hint' => 'Copie uma destas frases e peça para a sua IA conectada ao EHDA.',

    'pages' => [
        'dashboard' => [
            'title' => 'Dashboard',
            'about' => 'Resumo do dia: o que pede atenção agora nos seus editais, orçamentos e pós-venda.',
            'can_do' => [
                'Ver os alertas de atenção: resultados pendentes, sessões próximas e orçamentos sem resposta.',
                'Acompanhar os indicadores do período.',
                'Abrir qualquer alerta para ir direto ao item.',
            ],
            'prompts' => [
                'O que precisa da minha atenção hoje no EHDA?',
                'Me dê um resumo do painel de hoje.',
            ],
        ],

        'tenders' => [
            'title' => 'Editais',
            'about' => 'Todos os editais da sua empresa, com situação, data da sessão e órgão. Os pendentes aparecem primeiro.',
            'can_do' => [
                'Filtrar por situação (pendentes, agendados, com itens vencidos, impugnados).',
                'Pesquisar por número, UASG, objeto ou órgão.',
                'Exportar a lista filtrada ou cadastrar um novo edital.',
            ],
            'prompts' => [
                'Quais editais estão pendentes e quando são as próximas sessões?',
                'Liste os editais com itens vencidos neste mês.',
                'Busque o edital de número [número] e resuma os itens dele.',
            ],
        ],
        'tenders_form' => [
            'title' => 'Edital',
            'about' => 'Cadastro do edital: órgão, número, UASG, data e hora da sessão e os itens disputados.',
            'can_do' => [
                'Preencher os dados do edital e incluir cada item com quantidade e valor de referência.',
                'Anexar os documentos específicos deste edital.',
                'Depois da sessão, informar o resultado de cada item na tela de pós-venda.',
            ],
            'prompts' => [
                'Crie um edital com o número, órgão, data da sessão e itens que eu vou informar.',
            ],
        ],
        'tenders_documents' => [
            'title' => 'Documentos do edital',
            'about' => 'Documentos específicos deste edital, como o edital completo, anexos e propostas.',
            'can_do' => [
                'Anexar os arquivos do edital e conferir os já enviados.',
                'Vincular documentos gerais da empresa que este edital exige.',
            ],
        ],
        'tenders_clarifications' => [
            'title' => 'Esclarecimentos',
            'about' => 'Pedidos de esclarecimento e impugnações enviados ao órgão sobre este edital, com as respostas recebidas.',
            'can_do' => [
                'Registrar um novo pedido de esclarecimento ou impugnação.',
                'Acompanhar a resposta do órgão e a data de cada registro.',
            ],
        ],
        'tenders_show' => [
            'title' => 'Edital',
            'about' => 'Visão completa de um edital: itens, resultado, documentos, esclarecimentos e histórico.',
            'can_do' => [
                'Conferir os itens e a situação de cada um.',
                'Registrar esclarecimentos e documentos do edital.',
                'Abrir o pós-venda quando houver itens vencidos.',
            ],
            'prompts' => [
                'Resuma o edital [número] com itens, situação e próximos passos.',
            ],
        ],

        'quotes' => [
            'title' => 'Orçamentos',
            'about' => 'Pedidos de preço enviados aos fornecedores, com a resposta de cada um e o status do pedido.',
            'can_do' => [
                'Acompanhar os orçamentos sem resposta.',
                'Registrar a resposta do fornecedor.',
                'Comparar as respostas antes de escolher o fornecedor.',
            ],
            'prompts' => [
                'Quais orçamentos estão sem resposta de fornecedor?',
                'Registre a resposta do orçamento [código] com o preço [valor].',
            ],
        ],
        'quotes_create' => [
            'title' => 'Solicitar orçamento',
            'about' => 'Escolha os produtos e os fornecedores que vão receber o pedido de preço.',
            'can_do' => [
                'Selecionar os itens e os fornecedores do segmento.',
                'Definir a data limite de resposta.',
                'Acompanhar as respostas na lista de orçamentos.',
            ],
        ],
        'quotes_compare' => [
            'title' => 'Comparativo de orçamentos',
            'about' => 'Respostas dos fornecedores lado a lado, com o menor preço destacado em cada item.',
            'can_do' => [
                'Comparar preço, frete e prazo de cada fornecedor.',
                'Ver qual fornecedor tem o menor valor por item.',
                'Escolher o fornecedor para o edital.',
            ],
            'prompts' => [
                'Compare os orçamentos do edital [número] e diga qual tem o menor custo total.',
            ],
        ],

        'post_sale_result' => [
            'title' => 'Resultado e pós-venda',
            'about' => 'Registro do resultado da sessão, item por item: o que foi vencido, o que foi perdido e o que ficou pendente.',
            'can_do' => [
                'Marcar cada item como vencido, perdido ou pendente.',
                'Ver o histórico de alterações do resultado.',
                'Seguir para a nota de empenho dos itens vencidos.',
            ],
        ],
        'post_sale_note' => [
            'title' => 'Nota de empenho',
            'about' => 'Empenho emitido pelo órgão para os itens vencidos. É o ponto de partida do pós-venda.',
            'can_do' => [
                'Cadastrar o número e os itens do empenho.',
                'Acompanhar as compras e as notas fiscais ligadas ao empenho.',
                'Ver a margem do empenho.',
            ],
            'prompts' => [
                'Mostre as margens do pós-venda do edital [número].',
            ],
        ],
        'post_sale_purchase' => [
            'title' => 'Compra',
            'about' => 'Compra do item junto ao fornecedor, para atender o empenho. Define o custo do item vendido.',
            'can_do' => [
                'Informar fornecedor, quantidade e preço de compra.',
                'Ver como o custo afeta a margem do item.',
            ],
        ],
        'post_sale_invoice' => [
            'title' => 'Nota fiscal',
            'about' => 'Nota fiscal emitida para o empenho. Permite conferir o faturamento contra o valor empenhado.',
            'can_do' => [
                'Registrar número, data e valor da nota.',
                'Ver o saldo do empenho que ainda não foi faturado.',
            ],
        ],

        'calculator' => [
            'title' => 'Calculadora de precificação',
            'about' => 'Simule o preço de um lance e veja se a negociação compensa antes de dar o lance.',
            'can_do' => [
                'Informar custos, impostos e margem desejada.',
                'Ver o preço mínimo e se o lance fica viável.',
                'Salvar a simulação para consultar depois.',
            ],
            'prompts' => [
                'Simule o preço de venda do produto [nome] com custo [valor] e margem de [percentual].',
            ],
        ],
        'calculator_saved' => [
            'title' => 'Simulações salvas',
            'about' => 'Simulações de preço que você guardou para consultar ou reabrir.',
            'can_do' => [
                'Reabrir uma simulação para ajustar o lance.',
                'Ver o resultado de cada simulação salva.',
            ],
        ],

        'documents' => [
            'title' => 'Documentações',
            'about' => 'Documentos gerais da empresa, como certidões e atestados, que podem ser vinculados a vários editais.',
            'can_do' => [
                'Cadastrar documentos com a data de vencimento.',
                'Receber alerta antes de cada vencimento.',
                'Vincular o documento aos editais que precisam dele.',
            ],
        ],
        'documents_form' => [
            'title' => 'Documento',
            'about' => 'Cadastro de um documento geral da empresa, com validade e arquivo.',
            'can_do' => [
                'Informar nome, descrição e data de vencimento.',
                'Anexar o arquivo do documento (PDF ou imagem).',
            ],
        ],

        'products' => [
            'title' => 'Produtos e serviços',
            'about' => 'Catálogo de produtos e serviços que a empresa vende aos órgãos públicos.',
            'can_do' => [
                'Cadastrar produtos e serviços com unidade e descrição.',
                'Organizar os itens por segmento.',
                'Vincular fornecedores a cada produto.',
            ],
        ],
        'products_form' => [
            'title' => 'Produto ou serviço',
            'about' => 'Dados do produto ou serviço que aparece nos editais e orçamentos.',
            'can_do' => [
                'Informar nome, unidade e descrição.',
                'Escolher o segmento e os fornecedores que o fornecem.',
            ],
        ],
        'segments_form' => [
            'title' => 'Segmento',
            'about' => 'Agrupamento de produtos e serviços, usado para organizar o catálogo e os pedidos de orçamento.',
            'can_do' => [
                'Dar um nome claro ao segmento.',
                'Usar o segmento para filtrar produtos e fornecedores.',
            ],
        ],

        'suppliers' => [
            'title' => 'Fornecedores',
            'about' => 'Fornecedores cadastrados, com contatos e o catálogo de produtos que cada um oferece.',
            'can_do' => [
                'Cadastrar fornecedores e seus contatos.',
                'Pesquisar por nome ou segmento.',
                'Abrir um fornecedor para ver o catálogo.',
            ],
            'prompts' => [
                'Liste os fornecedores do segmento [segmento].',
                'Cadastre o fornecedor [nome] com o contato [e-mail ou telefone].',
            ],
        ],
        'suppliers_show' => [
            'title' => 'Fornecedor',
            'about' => 'Ficha do fornecedor: dados, contatos e catálogo de produtos.',
            'can_do' => [
                'Editar os dados e os contatos.',
                'Vincular produtos ao catálogo do fornecedor.',
            ],
            'prompts' => [
                'Adicione um contato [nome] ao fornecedor [nome].',
            ],
        ],

        'public_bodies' => [
            'title' => 'Órgãos públicos',
            'about' => 'Cadastro dos órgãos públicos para os quais a empresa vende.',
            'can_do' => [
                'Cadastrar o órgão com o nome.',
                'Pesquisar órgãos já cadastrados e filtrar por esfera e UF.',
            ],
        ],
        'public_bodies_form' => [
            'title' => 'Órgão público',
            'about' => 'Dados do órgão público que aparece nos editais. Só o nome é obrigatório; os dados complementares são opcionais.',
            'can_do' => [
                'Informar o nome e, se quiser, os dados complementares: CNPJ, esfera, poder, UF, cidade, endereço, contatos e responsável.',
                'Ver um aviso se o CNPJ já estiver em outro órgão ou tiver dígito verificador inválido; o cadastro é salvo mesmo assim.',
            ],
            'prompts' => [
                'Pesquise na internet sobre [nome do órgão] e traga todos os dados que possam ser cadastrados no sistema. Mostre antes para eu revisar; só cadastre depois que eu confirmar.',
            ],
        ],

        'admin_companies' => [
            'title' => 'Empresas',
            'about' => 'Empresas clientes do EHDA, com situação e plano de cada uma. Visível só para o administrador da plataforma.',
            'can_do' => [
                'Cadastrar uma nova empresa cliente.',
                'Ver a situação e o plano de cada empresa.',
            ],
        ],
        'admin_company_form' => [
            'title' => 'Empresa',
            'about' => 'Dados da empresa cliente e os acessos iniciais do responsável.',
            'can_do' => [
                'Informar nome, CNPJ e dados de contato.',
                'Definir o status de acesso da empresa.',
            ],
        ],
        'admin_company_credentials' => [
            'title' => 'Empresa criada',
            'about' => 'Credenciais iniciais da empresa recém-criada. Entregue-as ao responsável por um canal seguro.',
            'can_do' => [
                'Copiar as credenciais de acesso.',
                'Orientar o responsável a trocar a senha no primeiro acesso.',
            ],
        ],
        'admin_company_plan' => [
            'title' => 'Plano da empresa',
            'about' => 'Plano atual da empresa cliente, com cotas e datas de vigência.',
            'can_do' => [
                'Trocar o plano da empresa.',
                'Ver cotas de usuários e de armazenamento.',
            ],
        ],
        'admin_plans' => [
            'title' => 'Planos e cotas de armazenamento',
            'about' => 'Define quanto de armazenamento cada plano tem. Vale para todas as empresas daquele plano; reduzir a cota não apaga nada.',
            'can_do' => [
                'Ajustar a cota de armazenamento de cada plano.',
                'Conferir quais recursos cada plano inclui, como o plano de IA.',
            ],
        ],
        'admin_finance' => [
            'title' => 'Financeiro',
            'about' => 'Receita da plataforma, calculada a partir das assinaturas. Visível só para o administrador da plataforma.',
            'can_do' => [
                'Acompanhar o MRR, o resultado líquido e os últimos 12 meses.',
                'Ver as assinaturas em risco de atraso.',
            ],
        ],
        'admin_finance_expenses' => [
            'title' => 'Saídas da plataforma',
            'about' => 'Lançamentos de imposto, investimento, compra e outros gastos da plataforma. Não se edita nem se apaga: para corrigir, estorne e lance de novo.',
            'can_do' => [
                'Registrar uma nova saída com data, valor e categoria.',
                'Estornar um lançamento errado.',
            ],
        ],

        'settings_company' => [
            'title' => 'Empresa',
            'about' => 'Dados e alertas da sua empresa.',
            'can_do' => [
                'Atualizar nome, CNPJ e dados de contato.',
                'Escolher os alertas por e-mail da empresa.',
            ],
        ],
        'settings_users' => [
            'title' => 'Usuários',
            'about' => 'Usuários da sua empresa. Todos pertencem à empresa e só o perfil Admin gerencia acessos.',
            'can_do' => [
                'Cadastrar um usuário e definir o perfil.',
                'Ajustar permissões individuais ou redefinir credenciais.',
            ],
        ],
        'settings_users_form' => [
            'title' => 'Usuário',
            'about' => 'Dados e perfil do usuário da sua empresa.',
            'can_do' => [
                'Informar nome, e-mail e perfil.',
                'Desativar o acesso de quem saiu da empresa.',
            ],
        ],
        'settings_users_credentials' => [
            'title' => 'Usuário criado',
            'about' => 'Credenciais iniciais do usuário recém-criado. Entregue-as por um canal seguro.',
            'can_do' => [
                'Copiar as credenciais de acesso.',
                'Orientar o usuário a trocar a senha no primeiro acesso.',
            ],
        ],
        'settings_users_permissions' => [
            'title' => 'Permissões do usuário',
            'about' => 'Cada ação pode herdar do perfil, ser permitida ou negada só para este usuário.',
            'can_do' => [
                'Liberar ou bloquear ações por módulo para este usuário.',
                'Ver o resultado final de cada permissão.',
            ],
        ],
        'settings_roles' => [
            'title' => 'Perfis e permissões',
            'about' => 'Cada perfil define o que o usuário pode ver, criar, editar, excluir e exportar em cada módulo.',
            'can_do' => [
                'Criar um perfil novo.',
                'Ajustar as permissões de cada módulo.',
            ],
        ],
        'settings_roles_form' => [
            'title' => 'Perfil',
            'about' => 'Nome do perfil e a matriz de permissões por módulo.',
            'can_do' => [
                'Marcar o que o perfil pode ver, criar, editar, excluir e exportar.',
            ],
        ],
        'settings_mcp' => [
            'title' => 'Conectar minha IA',
            'about' => 'Ligue o EHDA a uma IA, como o Claude, para consultar editais, fornecedores e a calculadora em linguagem natural.',
            'can_do' => [
                'Gerar a conexão para o seu aplicativo de IA.',
                'Ver e revogar os acessos já concedidos.',
                'Conferir o registro de uso da IA.',
            ],
        ],
        'settings_logs' => [
            'title' => 'Logs',
            'about' => 'Tudo o que aconteceu na empresa: quem fez o quê e quando. Os registros são gerados pelo sistema e não podem ser editados.',
            'can_do' => [
                'Filtrar por usuário, módulo ou período.',
                'Ver os detalhes de cada ação registrada.',
            ],
        ],
        'settings_storage' => [
            'title' => 'Armazenamento',
            'about' => 'Espaço usado por documentos, anexos e PDFs da empresa, dentro da cota do plano.',
            'can_do' => [
                'Ver quanto espaço está em uso e quanto resta.',
                'Identificar o que ocupa mais espaço.',
            ],
        ],

        'oauth_authorize' => [
            'title' => 'Conectar IA ao EHDA',
            'about' => 'Você está autorizando um aplicativo de IA a acessar o EHDA em seu nome. Ele só enxerga o que o seu perfil permite.',
            'can_do' => [
                'Conferir o nome do aplicativo antes de autorizar.',
                'Autorizar ou recusar o acesso.',
                'Revogar o acesso depois em "Conectar minha IA".',
            ],
        ],
    ],
];
