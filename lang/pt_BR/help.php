<?php

// Ajuda de cada tela (ícone "i" ao lado do título). "about", "can_do" e "steps" valem para todos os planos;
// "prompts" e "tips" (dicas para a IA) aparecem só para empresas com o plano de IA (MCP).
// Escreva em linguagem simples: frases curtas, sem siglas sem explicação.
return [
    'button' => 'Sobre esta tela',
    'close' => 'Fechar',
    'copy' => 'Copiar',
    'copied' => 'Copiado!',
    'can_do_title' => 'O que você pode fazer aqui',
    'steps_title' => 'Passo a passo',
    'prompts_title' => 'Dicas de prompt para a IA',
    'prompts_hint' => 'Copie uma destas frases e cole na sua IA conectada ao EHDA. Troque o que está entre colchetes pelo seu dado.',
    'tips_title' => 'Dicas para usar a IA melhor',

    'pages' => [
        'dashboard' => [
            'title' => 'Painel',
            'about' => 'É a sua tela inicial. Mostra, em uma olhada, o que precisa de atenção hoje: editais com sessão perto, orçamentos sem resposta e pagamentos ou entregas pendentes.',
            'can_do' => [
                'Ver os alertas de atenção, com a cor indicando a urgência.',
                'Conferir os números do período para saber como está a empresa.',
                'Clicar em qualquer alerta para ir direto ao edital, orçamento ou pedido.',
            ],
            'steps' => [
                'Comece pelos alertas no topo: os mais urgentes vêm primeiro.',
                'Clique no alerta para resolver o que ele pede.',
                'Volte ao painel depois: os alertas resolvidos saem da lista.',
            ],
            'prompts' => [
                'O que precisa da minha atenção hoje no EHDA?',
                'Me dê um resumo do painel de hoje, em tópicos curtos.',
                'Quais sessões de edital acontecem nos próximos 7 dias e o que falta em cada uma?',
            ],
            'tips' => [
                'Peça sempre um período: "neste mês" ou "nos próximos 7 dias" deixa a resposta mais útil.',
            ],
        ],

        'tenders' => [
            'title' => 'Editais',
            'about' => 'Aqui ficam todos os editais da sua empresa: as licitações em que você participa ou pretende participar. Cada linha mostra o órgão, a data da sessão e a situação. Os editais pendentes aparecem primeiro.',
            'can_do' => [
                'Filtrar por situação: pendentes, agendados, com itens vencidos ou impugnados.',
                'Pesquisar por número, UASG (código do órgão), objeto ou nome do órgão.',
                'Cadastrar um edital novo ou abrir um já existente.',
            ],
            'steps' => [
                'Para achar um edital, digite o número ou o nome do órgão no campo de busca.',
                'Use os filtros para ver só o que importa, como os pendentes.',
                'Clique no edital para ver os itens, os documentos e o resultado.',
            ],
            'prompts' => [
                'Quais editais estão pendentes e quando são as próximas sessões?',
                'Liste os editais com itens vencidos neste mês.',
                'Busque o edital de número [número] e resuma os itens dele.',
            ],
            'tips' => [
                'Dê o número completo do edital ou o código UASG. Assim a IA acha o certo de primeira.',
                'Peça primeiro a lista e só depois a ação. Ex.: "liste" antes de "marque como vencido".',
            ],
        ],
        'tenders_form' => [
            'title' => 'Edital',
            'about' => 'Cadastro do edital. Aqui você informa o órgão, o número, a UASG, a data e a hora da sessão e os itens disputados, com quantidade e valor de referência.',
            'can_do' => [
                'Preencher os dados gerais do edital.',
                'Incluir cada item com quantidade e valor de referência.',
                'Salvar e voltar depois para completar o que faltar.',
            ],
            'steps' => [
                'Escolha o órgão. Se ele não existir, cadastre-o antes.',
                'Informe o número e a data e a hora da sessão. Elas avisam você antes da disputa.',
                'Adicione cada item do edital, com quantidade e valor de referência.',
                'Salve. Depois da sessão, registre o resultado na tela de resultado.',
            ],
            'prompts' => [
                'Crie um edital com o número [número], órgão [órgão], data da sessão [data] e os itens que eu vou informar.',
                'Adicione ao edital [número] o item [descrição], quantidade [quantidade] e valor de referência [valor].',
            ],
            'tips' => [
                'Na criação, diga tudo de uma vez: número, órgão, data e itens. A IA preenche em uma só ação.',
            ],
        ],
        'tenders_documents' => [
            'title' => 'Documentos do edital',
            'about' => 'Os arquivos específicos deste edital, como o edital completo, os anexos e as propostas. Ficam guardados junto dele, para você não precisar procurar depois.',
            'can_do' => [
                'Anexar os arquivos do edital.',
                'Conferir quais arquivos já foram enviados.',
                'Vincular documentos gerais da empresa que este edital pede, como certidões.',
            ],
            'steps' => [
                'Clique em anexar e escolha o arquivo do seu computador.',
                'Dê um nome claro ao arquivo, como "Proposta assinada".',
                'Para um documento geral, use o vínculo com as documentações da empresa.',
            ],
        ],
        'tenders_clarifications' => [
            'title' => 'Esclarecimentos',
            'about' => 'Os pedidos de esclarecimento e as impugnações enviados ao órgão sobre este edital, com a resposta de cada um. Assim você tem o histórico de tudo o que foi perguntado.',
            'can_do' => [
                'Registrar um novo pedido de esclarecimento ou de impugnação.',
                'Acompanhar a resposta do órgão e a data de cada registro.',
            ],
            'steps' => [
                'Clique em novo registro e escolha se é esclarecimento ou impugnação.',
                'Descreva a dúvida de forma objetiva e cite o item do edital.',
                'Quando o órgão responder, anote a resposta aqui.',
            ],
        ],
        'tenders_show' => [
            'title' => 'Edital',
            'about' => 'Visão completa de um edital: itens, resultado, documentos, esclarecimentos e histórico de alterações. É a tela para acompanhar o edital do começo ao fim.',
            'can_do' => [
                'Conferir os itens e a situação de cada um.',
                'Registrar esclarecimentos e anexar documentos.',
                'Abrir o pós-venda quando houver itens vencidos.',
            ],
            'steps' => [
                'Use as abas no topo para mudar entre itens, documentos e esclarecimentos.',
                'Confira a situação de cada item antes da sessão.',
                'Depois da sessão, registre o resultado e siga para o pós-venda.',
            ],
            'prompts' => [
                'Resuma o edital [número] com itens, situação e próximos passos.',
                'No edital [número], quais itens ainda estão sem resultado?',
            ],
            'tips' => [
                'Pergunte por prazos: "o que vence no edital [número] nos próximos 3 dias?" dá uma resposta mais prática.',
            ],
        ],

        'quotes' => [
            'title' => 'Orçamentos',
            'about' => 'Pedidos de preço enviados aos fornecedores. Cada pedido mostra quem respondeu, quem ainda não respondeu e o prazo. Você usa esta lista para fechar o preço antes de dar o lance.',
            'can_do' => [
                'Acompanhar os orçamentos que ainda não têm resposta.',
                'Registrar a resposta que chegou do fornecedor.',
                'Comparar as respostas antes de escolher o fornecedor.',
            ],
            'steps' => [
                'Veja primeiro os orçamentos sem resposta, que aparecem com aviso.',
                'Abra o orçamento e registre o preço, o frete e o prazo que o fornecedor informou.',
                'Quando tiver duas ou mais respostas, use o comparativo.',
            ],
            'prompts' => [
                'Quais orçamentos estão sem resposta de fornecedor?',
                'Registre a resposta do orçamento [código] com o preço [valor] e o prazo de [dias] dias.',
            ],
            'tips' => [
                'Diga o código do orçamento quando souber. Se não souber, diga o produto e a data do pedido.',
            ],
        ],
        'quotes_create' => [
            'title' => 'Solicitar orçamento',
            'about' => 'Aqui você pede preço aos fornecedores. Escolha os produtos e os fornecedores do segmento que vão receber o pedido, e defina até quando eles podem responder.',
            'can_do' => [
                'Selecionar os itens que precisa cotar.',
                'Escolher os fornecedores que vão receber o pedido.',
                'Definir a data limite de resposta.',
            ],
            'steps' => [
                'Marque os produtos do pedido.',
                'Marque os fornecedores. Se a lista estiver vazia, cadastre-os antes.',
                'Defina a data limite e envie. As respostas aparecem na lista de orçamentos.',
            ],
            'prompts' => [
                'Solicite orçamento dos produtos [nomes] aos fornecedores do segmento [segmento], com prazo até [data].',
            ],
        ],
        'quotes_show' => [
            'title' => 'Orçamento',
            'about' => 'Os detalhes de um pedido de preço: produto, fornecedor, prazo, as metas de preço e a resposta do fornecedor. Quando o pedido ainda está aberto, você registra a resposta aqui.',
            'can_do' => [
                'Ver o produto, o fornecedor e a data do pedido.',
                'Registrar a resposta: preço, frete e prazo de entrega.',
                'Enviar o pedido por e-mail ao fornecedor, quando houver um e-mail cadastrado.',
            ],
            'steps' => [
                'Confira o produto e o fornecedor no topo.',
                'Preencha o preço, o frete e o prazo que o fornecedor informou.',
                'Salve. Se o orçamento não puder mais ser editado, a tela fica só para leitura.',
            ],
            'prompts' => [
                'Registre a resposta do orçamento [código]: preço [valor], frete [valor] e prazo de [dias] dias.',
            ],
            'tips' => [
                'Se o fornecedor mandou a resposta por e-mail ou WhatsApp, cole o texto para a IA e peça para ela extrair os valores.',
            ],
        ],
        'quotes_compare' => [
            'title' => 'Comparativo de orçamentos',
            'about' => 'As respostas dos fornecedores lado a lado, com o menor preço destacado em cada item. Serve para decidir com quem fechar, olhando preço, frete e prazo juntos.',
            'can_do' => [
                'Comparar preço, frete e prazo de cada fornecedor.',
                'Ver qual fornecedor tem o menor valor em cada item.',
                'Escolher o fornecedor para o edital.',
            ],
            'steps' => [
                'Escolha o pedido ou o edital que quer comparar.',
                'Leia o menor preço de cada item, destacado na cor.',
                'Confira o frete e o prazo antes de decidir, porque o mais barato nem sempre é o melhor.',
            ],
            'prompts' => [
                'Compare os orçamentos do edital [número] e diga qual tem o menor custo total.',
                'Entre os fornecedores que responderam, qual tem o menor custo total somando frete, e qual entrega mais rápido?',
            ],
            'tips' => [
                'Peça o custo total, não só o preço unitário. Frete e prazo mudam a decisão.',
            ],
        ],

        'post_sale_result' => [
            'title' => 'Resultado e pós-venda',
            'about' => 'Aqui você registra o resultado da sessão item por item: o que foi vencido, o que foi perdido e o que ficou pendente. Tudo o que foi vencido segue para o pós-venda.',
            'can_do' => [
                'Marcar cada item como vencido, perdido ou pendente.',
                'Ver o histórico de cada mudança feita no resultado.',
                'Seguir para a nota de empenho dos itens vencidos.',
            ],
            'steps' => [
                'Marque o resultado de cada item, logo após a sessão.',
                'Para os itens vencidos, cadastre a nota de empenho que o órgão emitir.',
                'Itens marcados como pendentes continuam na lista até você definir o resultado.',
            ],
            'prompts' => [
                'Quais itens do edital [número] ainda estão sem resultado?',
            ],
        ],
        'post_sale_note' => [
            'title' => 'Nota de empenho',
            'about' => 'O empenho é o documento em que o órgão reserva o dinheiro para comprar de você. Ele começa o pós-venda: aqui você cadastra os itens e acompanha as compras e as notas fiscais ligadas a ele.',
            'can_do' => [
                'Cadastrar o número e os itens do empenho.',
                'Acompanhar as compras e as notas fiscais ligadas ao empenho.',
                'Ver a margem de lucro do empenho.',
            ],
            'steps' => [
                'Informe o número do empenho e confira se os itens batem com o edital.',
                'Cadastre as compras feitas para atender o empenho.',
                'Emita a nota fiscal e registre-a aqui para fechar o faturamento.',
            ],
            'prompts' => [
                'Mostre as margens do pós-venda do edital [número].',
            ],
        ],
        'post_sale_purchase' => [
            'title' => 'Compra',
            'about' => 'A compra que você fez do fornecedor para atender o empenho. O preço pago define o custo do item, e é esse custo que mostra a sua margem.',
            'can_do' => [
                'Informar o fornecedor, a quantidade e o preço de compra.',
                'Ver como o custo afeta a margem do item.',
            ],
            'steps' => [
                'Escolha o fornecedor e o item do empenho.',
                'Informe a quantidade e o preço pago, sem impostos de venda.',
                'Salve e confira a margem que aparece.',
            ],
        ],
        'post_sale_invoice' => [
            'title' => 'Nota fiscal',
            'about' => 'A nota fiscal emitida para o empenho. Aqui você confere quanto já foi faturado e quanto ainda falta faturar.',
            'can_do' => [
                'Registrar o número, a data e o valor da nota.',
                'Ver o saldo do empenho que ainda não foi faturado.',
            ],
            'steps' => [
                'Digite o número e a data da nota.',
                'Informe o valor. O sistema mostra quanto sobra do empenho.',
                'Salve. Se o saldo chegar a zero, o empenho está todo faturado.',
            ],
        ],

        'calculator' => [
            'title' => 'Calculadora de precificação',
            'about' => 'Aqui você descobre o menor preço que pode dar no lance sem ter prejuízo. Informe seus custos, impostos e a margem que quer ganhar, e a calculadora mostra se o lance compensa.',
            'can_do' => [
                'Informar custos, impostos e a margem desejada.',
                'Ver o preço mínimo e se o lance fica viável.',
                'Salvar a simulação para consultar ou reabrir depois.',
            ],
            'steps' => [
                'Escolha o produto ou digite o nome dele.',
                'Preencha os custos e os impostos. Use valores por unidade.',
                'Veja o preço mínimo. Se estiver acima do valor de referência, o lance não compensa.',
                'Salve a simulação se quiser guardar a conta.',
            ],
            'prompts' => [
                'Simule o preço de venda do produto [nome] com custo [valor] e margem de [percentual].',
                'Qual o menor lance que eu posso dar no produto [nome], se o custo é [valor] e eu quero [percentual] de margem?',
            ],
            'tips' => [
                'Peça a simulação pelo nome do produto e pelo custo. A IA calcula e salva a conta para você.',
                'Se a margem mudar, peça "refaça com margem de X%" em vez de começar do zero.',
            ],
        ],
        'calculator_saved' => [
            'title' => 'Simulações salvas',
            'about' => 'As contas de preço que você guardou. Use esta lista para reabrir uma simulação e ajustar o lance sem refazer tudo.',
            'can_do' => [
                'Reabrir uma simulação para ajustar o lance.',
                'Ver o resultado de cada simulação salva.',
            ],
            'steps' => [
                'Procure a simulação pelo nome do produto ou pela data.',
                'Clique para reabrir e mude o valor que quiser.',
            ],
            'prompts' => [
                'Liste as simulações salvas do produto [nome] e compare o preço mínimo de cada uma.',
            ],
        ],

        'documents' => [
            'title' => 'Documentações',
            'about' => 'Os documentos gerais da empresa, como certidões e atestados. Você cadastra uma vez e vincula a cada edital que pede o documento. O sistema avisa antes de cada vencimento.',
            'can_do' => [
                'Cadastrar documentos com a data de vencimento.',
                'Receber aviso antes de cada vencimento.',
                'Vincular o documento aos editais que precisam dele.',
            ],
            'steps' => [
                'Clique em novo documento e preencha o nome e a validade.',
                'Anexe o arquivo em PDF ou imagem.',
                'Quando um documento estiver perto de vencer, renove-o e troque o arquivo.',
            ],
            'prompts' => [
                'Quais documentos da empresa vencem nos próximos 30 dias?',
            ],
            'tips' => [
                'Pergunte antes de cada edital: "quais documentos vencem antes da sessão do edital [número]?"',
            ],
        ],
        'documents_form' => [
            'title' => 'Documento',
            'about' => 'Cadastro de um documento geral da empresa, com a validade e o arquivo.',
            'can_do' => [
                'Informar o nome, a descrição e a data de vencimento.',
                'Anexar o arquivo do documento, em PDF ou imagem.',
            ],
            'steps' => [
                'Dê um nome claro, como "Certidão negativa federal".',
                'Informe a data de vencimento que está no documento.',
                'Anexe o arquivo e salve.',
            ],
        ],

        'products' => [
            'title' => 'Produtos e serviços',
            'about' => 'O catálogo do que a empresa vende aos órgãos públicos. É daqui que saem os itens para editais, orçamentos e simulações de preço.',
            'can_do' => [
                'Cadastrar produtos e serviços com unidade e descrição.',
                'Organizar os itens por segmento.',
                'Vincular os fornecedores de cada produto.',
            ],
            'steps' => [
                'Clique em novo produto e dê um nome claro.',
                'Escolha a unidade de venda, como "caixa" ou "unidade".',
                'Escolha o segmento e os fornecedores que fornecem o produto.',
            ],
            'prompts' => [
                'Liste os produtos do segmento [segmento] e quais fornecedores os vendem.',
            ],
            'tips' => [
                'Cadastre o produto com o nome que o edital usa. Assim a busca acha o item certo.',
            ],
        ],
        'products_form' => [
            'title' => 'Produto ou serviço',
            'about' => 'Os dados do produto ou serviço que aparece nos editais e orçamentos.',
            'can_do' => [
                'Informar o nome, a unidade e a descrição.',
                'Escolher o segmento e os fornecedores que fornecem o produto.',
            ],
            'steps' => [
                'Preencha o nome e a unidade.',
                'Escreva uma descrição curta, com as características que o edital costuma pedir.',
                'Escolha o segmento e os fornecedores e salve.',
            ],
        ],
        'segments_form' => [
            'title' => 'Segmento',
            'about' => 'Um grupo de produtos e serviços parecidos, como "Material de limpeza". Ajuda a organizar o catálogo e a escolher os fornecedores dos pedidos de orçamento.',
            'can_do' => [
                'Dar um nome claro ao segmento.',
                'Usar o segmento para filtrar produtos e fornecedores.',
            ],
            'steps' => [
                'Digite um nome que a sua equipe reconheça logo.',
                'Salve. Depois, associe os produtos e fornecedores a ele.',
            ],
        ],

        'suppliers' => [
            'title' => 'Fornecedores',
            'about' => 'Os fornecedores cadastrados, com contatos e os produtos que cada um oferece. Eles recebem os pedidos de orçamento.',
            'can_do' => [
                'Cadastrar fornecedores e seus contatos.',
                'Pesquisar por nome ou segmento.',
                'Abrir um fornecedor para ver o catálogo.',
            ],
            'steps' => [
                'Clique em novo fornecedor e preencha nome e CNPJ.',
                'Adicione pelo menos um contato com e-mail ou telefone.',
                'Abra o fornecedor para vincular os produtos que ele vende.',
            ],
            'prompts' => [
                'Liste os fornecedores do segmento [segmento].',
                'Cadastre o fornecedor [nome] com o contato [e-mail ou telefone].',
            ],
            'tips' => [
                'Quando for cadastrar vários, mande a lista de uma vez. A IA cria todos em uma ação só.',
            ],
        ],
        'suppliers_show' => [
            'title' => 'Fornecedor',
            'about' => 'A ficha do fornecedor: dados, contatos e o catálogo de produtos que ele oferece.',
            'can_do' => [
                'Editar os dados e os contatos.',
                'Vincular produtos ao catálogo do fornecedor.',
            ],
            'steps' => [
                'Confira os dados de contato antes de enviar um pedido de orçamento.',
                'Adicione ou troque produtos do catálogo quando o fornecedor mudar a oferta.',
            ],
            'prompts' => [
                'Adicione um contato [nome] ao fornecedor [nome].',
            ],
        ],

        'public_bodies' => [
            'title' => 'Órgãos públicos',
            'about' => 'Os órgãos públicos para os quais a empresa vende, como prefeituras, universidades e hospitais. Ter o órgão cadastrado facilita criar editais e orçamentos.',
            'can_do' => [
                'Cadastrar o órgão pelo nome.',
                'Pesquisar órgãos já cadastrados.',
                'Filtrar por esfera (federal, estadual ou municipal) e por estado (UF).',
            ],
            'steps' => [
                'Pesquise antes de cadastrar, para não duplicar um órgão.',
                'Clique em novo órgão e informe o nome.',
                'Se tiver os dados completos, preencha o CNPJ e o endereço também.',
            ],
            'prompts' => [
                'Liste os órgãos cadastrados da UF [sigla] na esfera [federal, estadual ou municipal].',
            ],
        ],
        'public_bodies_form' => [
            'title' => 'Órgão público',
            'about' => 'Os dados do órgão que aparece nos editais. Só o nome é obrigatório. Os dados complementares, como CNPJ, endereço e contatos, são opcionais, mas ajudam muito.',
            'can_do' => [
                'Informar o nome e, se quiser, os dados complementares: CNPJ, esfera, poder, UF, cidade, endereço, contatos e responsável.',
                'Ver um aviso se o CNPJ já estiver em outro órgão ou tiver dígito verificador inválido. O cadastro é salvo mesmo assim.',
            ],
            'steps' => [
                'Digite o nome oficial do órgão.',
                'Se tiver, informe o CNPJ. O sistema confere se ele é válido.',
                'Preencha o endereço e o contato da pessoa responsável, se souber.',
                'Salve. Os dados completos ajudam a montar editais e orçamentos.',
            ],
            'prompts' => [
                'Pesquise na internet sobre [nome do órgão] e traga todos os dados que possam ser cadastrados no sistema. Mostre antes para eu revisar; só cadastre depois que eu confirmar.',
            ],
            'tips' => [
                'Peça para a IA mostrar os dados antes de salvar. Assim você confere o CNPJ e o endereço.',
            ],
        ],

        'admin_companies' => [
            'title' => 'Empresas',
            'about' => 'As empresas clientes do EHDA, com a situação e o plano de cada uma. Esta tela é só para o administrador da plataforma.',
            'can_do' => [
                'Cadastrar uma nova empresa cliente.',
                'Ver a situação e o plano de cada empresa.',
            ],
            'steps' => [
                'Para uma empresa nova, clique em nova empresa e preencha os dados.',
                'Na lista, abra a empresa para ver ou trocar o plano.',
            ],
        ],
        'admin_company_form' => [
            'title' => 'Empresa',
            'about' => 'Os dados da empresa cliente e os acessos iniciais do responsável.',
            'can_do' => [
                'Informar o nome, o CNPJ e os dados de contato.',
                'Definir a situação de acesso da empresa.',
            ],
            'steps' => [
                'Preencha os dados da empresa e do responsável.',
                'Escolha a situação de acesso e salve.',
                'Na tela seguinte, entregue as credenciais por um canal seguro.',
            ],
        ],
        'admin_company_credentials' => [
            'title' => 'Empresa criada',
            'about' => 'As credenciais iniciais da empresa recém-criada. Esta é a única vez em que elas aparecem completas.',
            'can_do' => [
                'Copiar as credenciais de acesso.',
                'Orientar o responsável a trocar a senha no primeiro acesso.',
            ],
            'steps' => [
                'Copie as credenciais agora.',
                'Envie ao responsável por um canal seguro, nunca por uma conversa aberta.',
            ],
        ],
        'admin_company_plan' => [
            'title' => 'Plano da empresa',
            'about' => 'O plano atual da empresa cliente, com as cotas de usuários e de armazenamento e as datas de vigência.',
            'can_do' => [
                'Trocar o plano da empresa.',
                'Ver as cotas de usuários e de armazenamento.',
            ],
            'steps' => [
                'Confira o plano atual e a data em que ele termina.',
                'Escolha o novo plano e salve. A mudança vale a partir de agora.',
            ],
        ],
        'admin_plans' => [
            'title' => 'Planos e cotas de armazenamento',
            'about' => 'Define quanto de armazenamento cada plano tem. A cota vale para todas as empresas daquele plano. Reduzir a cota não apaga nada que já foi guardado.',
            'can_do' => [
                'Ajustar a cota de armazenamento de cada plano.',
                'Conferir quais recursos cada plano inclui, como o plano de IA.',
            ],
            'steps' => [
                'Escolha o plano que quer ajustar.',
                'Digite a nova cota e salve.',
            ],
        ],
        'admin_finance' => [
            'title' => 'Financeiro',
            'about' => 'A receita da plataforma, calculada a partir das assinaturas. Esta tela é só para o administrador da plataforma.',
            'can_do' => [
                'Acompanhar o MRR (receita recorrente mensal) e o resultado líquido.',
                'Ver os últimos 12 meses.',
                'Ver as assinaturas em risco de atraso.',
            ],
            'steps' => [
                'Comece pelos números do topo: receita e resultado do mês.',
                'Confira as assinaturas em risco e entre em contato antes que atrasem.',
            ],
        ],
        'admin_finance_expenses' => [
            'title' => 'Saídas da plataforma',
            'about' => 'Os gastos da plataforma, como imposto, investimento e compras. Um lançamento não se edita nem se apaga. Para corrigir um erro, você estorna e lança de novo.',
            'can_do' => [
                'Registrar uma nova saída com data, valor e categoria.',
                'Estornar um lançamento errado.',
            ],
            'steps' => [
                'Clique em nova saída e informe data, valor e categoria.',
                'Se errou, estorne o lançamento e lance o valor certo.',
            ],
        ],
        'admin_pncp' => [
            'title' => 'Coleta do PNCP',
            'about' => 'Situação da coleta nacional de licitações abertas (PNCP). É só para leitura: mostra se a coleta está ligada, quando rodou pela última vez e quanto espaço ela usa.',
            'can_do' => [
                'Ver se a coleta está ligada e quando ela rodou com sucesso pela última vez.',
                'Acompanhar o volume de licitações, itens e arquivos coletados.',
                'Ver os relatos de demora na busca de itens e os erros mais recentes.',
            ],
            'steps' => [
                'Confira primeiro a situação: ligada e sem erro é o normal.',
                'Se o espaço passar do limite, a coleta para sozinha. Avise quem cuida do servidor.',
                'Na parte de erros, anote a data e a mensagem antes de pedir ajuda.',
            ],
        ],

        'admin_support_tickets' => [
            'title' => 'Chamados de suporte',
            'about' => 'Os pedidos de ajuda de todas as empresas. Os que aguardam a sua resposta aparecem primeiro.',
            'can_do' => [
                'Filtrar pela situação do chamado.',
                'Abrir um chamado para ler a conversa e responder.',
            ],
        ],
        'admin_support_tickets_show' => [
            'title' => 'Chamado',
            'about' => 'A conversa com o cliente, com a tela em que ele estava e o navegador usado.',
            'can_do' => [
                'Responder. O cliente recebe um aviso por e-mail.',
                'Acessar o sistema como o cliente, para ver o problema com os seus olhos.',
                'Encerrar o chamado quando estiver resolvido.',
            ],
        ],
        'support_tickets' => [
            'title' => 'Chamados de suporte',
            'about' => 'Aqui você fala direto com o suporte do EHDA e acompanha as respostas.',
            'can_do' => [
                'Abrir um chamado quando algo não funcionar ou ficar com dúvida.',
                'Ver a situação de cada chamado e ler as respostas.',
            ],
            'steps' => [
                'Clique em abrir chamado e conte o que aconteceu.',
                'Aguarde o aviso por e-mail quando o suporte responder.',
                'Abra o chamado para ler e continuar a conversa.',
            ],
        ],
        'support_tickets_form' => [
            'title' => 'Abrir chamado',
            'about' => 'Conte o problema com as suas palavras. Quanto mais detalhe, mais rápida a resposta.',
            'can_do' => [
                'Descrever o que você tentou fazer e o que apareceu.',
                'Conferir a tela em que o problema aconteceu, que já vem preenchida.',
            ],
        ],
        'support_tickets_show' => [
            'title' => 'Chamado',
            'about' => 'A conversa deste chamado com o suporte.',
            'can_do' => [
                'Ler as respostas e enviar novas mensagens.',
                'Encerrar o chamado quando o problema estiver resolvido.',
            ],
        ],

        'settings_company' => [
            'title' => 'Empresa',
            'about' => 'Os dados da sua empresa e os alertas por e-mail. As informações daqui aparecem em editais, orçamentos e documentos.',
            'can_do' => [
                'Atualizar o nome, o CNPJ e os dados de contato.',
                'Escolher os alertas por e-mail que a empresa recebe.',
            ],
            'steps' => [
                'Confira o CNPJ e o endereço, porque eles saem nos documentos.',
                'Marque os alertas que quer receber e salve.',
            ],
        ],
        'settings_users' => [
            'title' => 'Usuários',
            'about' => 'As pessoas que têm acesso ao EHDA pela sua empresa. Só quem tem o perfil Admin pode criar usuários e mudar acessos.',
            'can_do' => [
                'Cadastrar um usuário e escolher o perfil dele.',
                'Ajustar permissões individuais ou redefinir credenciais.',
            ],
            'steps' => [
                'Clique em novo usuário e informe nome, e-mail e perfil.',
                'Entregue as credenciais iniciais por um canal seguro.',
                'Quando alguém sair da empresa, desative o acesso dele.',
            ],
        ],
        'settings_users_form' => [
            'title' => 'Usuário',
            'about' => 'Os dados e o perfil de um usuário da sua empresa.',
            'can_do' => [
                'Informar nome, e-mail e perfil.',
                'Desativar o acesso de quem saiu da empresa.',
            ],
            'steps' => [
                'Escolha o perfil: ele define o que a pessoa pode ver e fazer.',
                'Salve. Se precisar de um acesso diferente, ajuste as permissões depois.',
            ],
        ],
        'settings_users_credentials' => [
            'title' => 'Usuário criado',
            'about' => 'As credenciais iniciais do usuário recém-criado. Esta é a única vez em que elas aparecem completas.',
            'can_do' => [
                'Copiar as credenciais de acesso.',
                'Orientar o usuário a trocar a senha no primeiro acesso.',
            ],
            'steps' => [
                'Copie as credenciais agora.',
                'Envie por um canal seguro e peça para a pessoa trocar a senha ao entrar.',
            ],
        ],
        'settings_users_permissions' => [
            'title' => 'Permissões do usuário',
            'about' => 'Cada ação pode seguir o perfil do usuário, ou ser liberada ou bloqueada só para esta pessoa.',
            'can_do' => [
                'Liberar ou bloquear ações por módulo para este usuário.',
                'Ver o resultado final de cada permissão.',
            ],
            'steps' => [
                'Escolha o módulo e marque o que muda para esta pessoa.',
                'Confira o resultado final antes de sair.',
            ],
        ],
        'settings_roles' => [
            'title' => 'Perfis e permissões',
            'about' => 'Cada perfil define o que a pessoa pode ver, criar, editar, excluir e exportar em cada módulo. Depois, basta escolher o perfil ao cadastrar um usuário.',
            'can_do' => [
                'Criar um perfil novo.',
                'Ajustar as permissões de cada módulo.',
            ],
            'steps' => [
                'Crie um perfil com um nome que explique o papel, como "Vendedor".',
                'Marque o que ele pode fazer em cada módulo.',
            ],
        ],
        'settings_roles_form' => [
            'title' => 'Perfil',
            'about' => 'O nome do perfil e a tabela de permissões por módulo.',
            'can_do' => [
                'Marcar o que o perfil pode ver, criar, editar, excluir e exportar.',
            ],
            'steps' => [
                'Dê um nome claro ao perfil.',
                'Marque as colunas de cada módulo e salve.',
            ],
        ],
        'settings_mcp' => [
            'title' => 'Conectar minha IA',
            'about' => 'Liga o EHDA a uma IA, como o Claude ou o ChatGPT. Depois de conectada, a IA consulta editais, fornecedores e a calculadora, e faz ações como criar um orçamento quando você pede em conversa.',
            'can_do' => [
                'Gerar a conexão para o seu aplicativo de IA.',
                'Ver e revogar os acessos já concedidos.',
                'Conferir o registro de uso da IA.',
            ],
            'steps' => [
                'Gere a conexão e copie o endereço mostrado na tela.',
                'No seu aplicativo de IA, adicione o conector com esse endereço e entre com a sua conta do EHDA.',
                'Teste com uma pergunta simples, como "quais editais estão pendentes?".',
                'Se perder o acesso de um aplicativo, revogue-o aqui.',
            ],
            'prompts' => [
                'Quais editais estão pendentes e quando são as próximas sessões?',
                'Liste os orçamentos sem resposta de fornecedor.',
            ],
            'tips' => [
                'Dê sempre o número, o código ou o nome exato. "Edital 123/2026" funciona melhor que "aquele edital".',
                'Peça primeiro para listar, e só depois para agir. Assim você confere antes de qualquer mudança.',
                'Antes de gravar algo, a IA mostra uma prévia. Leia a prévia e só então confirme.',
                'Se a IA não enxergar uma função nova, atualize o conector no aplicativo de IA. Não precisa mexer no EHDA.',
                'Para cadastros longos, peça em etapas: primeiro o órgão, depois o edital, depois os itens.',
                'Para análises, diga o objetivo: "qual fornecedor me dá o menor custo total?" é melhor que "compare tudo".',
            ],
        ],
        'settings_logs' => [
            'title' => 'Logs',
            'about' => 'O histórico da empresa: quem fez o quê e quando. Os registros são criados pelo sistema e não podem ser editados. Use para descobrir quem mudou um preço ou um edital.',
            'can_do' => [
                'Filtrar por usuário, módulo ou período.',
                'Ver os detalhes de cada ação registrada.',
            ],
            'steps' => [
                'Escolha o período e, se souber, o usuário ou o módulo.',
                'Clique no registro para ver o que foi alterado.',
            ],
        ],
        'settings_storage' => [
            'title' => 'Armazenamento',
            'about' => 'O espaço usado pelos documentos, anexos e PDFs da empresa, dentro da cota do seu plano.',
            'can_do' => [
                'Ver quanto espaço está em uso e quanto ainda resta.',
                'Identificar o que ocupa mais espaço.',
            ],
            'steps' => [
                'Veja o total usado e o que resta no plano.',
                'Se estiver quase cheio, apague anexos antigos que não são mais necessários.',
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
            'steps' => [
                'Confira se o nome do aplicativo é o que você quer conectar.',
                'Clique em autorizar. Se não reconhecer o aplicativo, recuse.',
            ],
        ],

        'public_notices' => [
            'title' => 'Licitações abertas',
            'about' => 'Licitações publicadas no PNCP (Portal Nacional de Contratações Públicas) que ainda estão abertas. Você busca, acha a que interessa e importa como edital, sem digitar tudo de novo.',
            'can_do' => [
                'Buscar por palavras, estado, modalidade, faixa de valor e data de encerramento.',
                'Abrir os detalhes de cada licitação, com itens e arquivos.',
                'Guardar as favoritas e comparar a licitação com a versão mais nova do PNCP.',
                'Importar a licitação como edital da sua empresa.',
            ],
            'steps' => [
                'Digite palavras do objeto, como "papel A4" ou "limpeza".',
                'Use os filtros para reduzir: estado, modalidade e valor.',
                'Clique na licitação para ver os itens e a data de encerramento.',
                'Se ela interessar, marque o coração para guardar e depois importe como edital.',
            ],
            'prompts' => [
                'Busque licitações abertas de papel A4 nos estados de [UF] e liste o órgão, o valor e a data de encerramento.',
                'Quais das minhas licitações favoritas encerram nos próximos 7 dias?',
            ],
            'tips' => [
                'Comece com poucas palavras e amplie se não achar nada. "Papel" acha mais que "papel sulfite A4 branco 75g".',
                'Na tela de um edital, peça: "resuma a licitação [número] e diga se os itens batem com o meu catálogo."',
            ],
        ],
        'public_notices_show' => [
            'title' => 'Licitação aberta',
            'about' => 'Os dados completos de uma licitação do PNCP: órgão, número, datas, valor estimado, itens e arquivos. Daqui você pode importar a licitação como edital.',
            'can_do' => [
                'Conferir datas de abertura e encerramento, modalidade e valor.',
                'Ver os itens e os arquivos (edital, anexos) da licitação.',
                'Abrir a versão original no PNCP.',
                'Importar como edital ou comparar com a versão mais nova.',
            ],
            'steps' => [
                'Confira a data de encerramento no topo. Ela diz quanto tempo você tem.',
                'Leia os itens. Se o valor não foi informado, isso é normal em licitações sigilosas.',
                'Baixe o edital e os anexos antes de decidir.',
                'Se decidir participar, clique em importar como edital.',
            ],
            'prompts' => [
                'Resuma a licitação [número] do órgão [órgão]: objeto, prazo, valor e itens.',
                'Na licitação [número], quais itens combinam com o meu catálogo de produtos?',
            ],
            'tips' => [
                'Peça o resumo antes de baixar o edital inteiro. Você economiza tempo e decide mais rápido.',
            ],
        ],
        'public_notices_import' => [
            'title' => 'Importar como edital',
            'about' => 'Cria um edital na sua empresa a partir da licitação do PNCP. Você escolhe quais itens trazer e completa o que faltar.',
            'can_do' => [
                'Escolher quais itens da licitação entram no seu edital.',
                'Continuar sem itens e cadastrá-los depois.',
                'Ver o valor de referência de cada item, quando houver.',
            ],
            'steps' => [
                'Marque os itens que você vai disputar.',
                'Confira o valor de referência de cada item.',
                'Clique em continuar para abrir o edital já preenchido e complete o que faltar.',
            ],
            'tips' => [
                'Se a licitação ainda não tiver itens na lista, continue sem eles e peça para a IA cadastrar depois.',
            ],
        ],
        'public_notices_favorites' => [
            'title' => 'Licitações favoritas',
            'about' => 'As licitações que você guardou com o coração, para acompanhar sem precisar buscar de novo. Por padrão, mostra as que ainda estão abertas.',
            'can_do' => [
                'Filtrar por abertas, encerradas ou todas.',
                'Ver quanto tempo falta para cada encerramento.',
                'Tirar uma licitação dos favoritos.',
            ],
            'steps' => [
                'Comece pelas abertas, ordenadas pelo que encerra primeiro.',
                'Abra a licitação para ver os detalhes e decidir.',
            ],
            'prompts' => [
                'Liste minhas licitações favoritas que ainda estão abertas, da que encerra primeiro para a última.',
            ],
        ],
        'kanban' => [
            'title' => 'Kanban',
            'about' => 'Quadros de tarefas da sua empresa. Cada quadro tem colunas, e cada tarefa é um cartão que anda de uma coluna para a outra até ficar concluída.',
            'can_do' => [
                'Abrir um quadro e acompanhar as tarefas.',
                'Criar um quadro para a empresa toda ou só para algumas pessoas.',
                'Ver quantos cartões estão em aberto e quantos venceram.',
            ],
            'steps' => [
                'Clique em "Novo quadro" e dê um nome, como "Entregas do mês".',
                'Escolha quem pode ver.',
                'Abra o quadro e adicione os cartões.',
            ],
        ],
        'kanban_form' => [
            'title' => 'Dados do quadro',
            'about' => 'O nome, a descrição e quem pode ver o quadro. Só quem criou o quadro e os administradores da empresa mudam estes dados.',
            'can_do' => [
                'Deixar o quadro aberto para a empresa toda.',
                'Deixar o quadro privado e marcar as pessoas que participam.',
            ],
        ],
        'kanban_board' => [
            'title' => 'Quadro',
            'about' => 'As tarefas do quadro, separadas por coluna. Cartão em vermelho passou do prazo.',
            'can_do' => [
                'Adicionar um cartão no fim de cada coluna.',
                'Arrastar um cartão para outra coluna, no computador.',
                'Ver só os cartões em que você é responsável.',
                'Ver no histórico quem mudou o quê.',
            ],
            'steps' => [
                'Escreva o título da tarefa no campo "Novo cartão" e clique em "Adicionar".',
                'Abra o cartão para incluir prazo, responsáveis e subtarefas.',
                'Quando a tarefa andar, arraste o cartão. No celular, abra o cartão e troque a coluna.',
            ],
        ],
        'kanban_card' => [
            'title' => 'Cartão',
            'about' => 'Os detalhes de uma tarefa: o que fazer, até quando, quem faz e em que coluna está.',
            'can_do' => [
                'Definir prazo, prioridade e responsáveis.',
                'Mudar o cartão de coluna.',
                'Dividir a tarefa em subtarefas e marcar as que já foram feitas.',
            ],
        ],
        'kanban_columns' => [
            'title' => 'Colunas do quadro',
            'about' => 'As etapas por onde os cartões passam. A coluna marcada como "conclui o cartão" encerra a tarefa quando o cartão chega nela.',
            'can_do' => [
                'Criar, renomear e mudar a ordem das colunas.',
                'Definir um limite de cartões, para a coluna avisar quando acumular.',
                'Excluir uma coluna vazia.',
            ],
        ],
        'public_notices_compare' => [
            'title' => 'Comparar com o PNCP',
            'about' => 'Mostra o que mudou na licitação desde que você a guardou. Assim você não perde uma alteração de data, de valor ou de item.',
            'can_do' => [
                'Ver as mudanças nos dados da licitação, como datas e valor.',
                'Ver itens incluídos, removidos ou alterados.',
                'Atualizar a sua cópia com a versão mais nova do PNCP.',
            ],
            'steps' => [
                'Leia primeiro a lista de mudanças gerais.',
                'Confira os itens incluídos, removidos ou alterados.',
                'Se estiver tudo certo, clique em atualizar para trazer a versão nova.',
            ],
            'tips' => [
                'Se a data de encerramento mudou, refaça o orçamento antes de dar o lance.',
            ],
        ],

        'search' => [
            'title' => 'Busca',
            'about' => 'Uma busca única em tudo o que está no EHDA: editais, orçamentos, fornecedores, produtos e órgãos. Digite uma palavra e veja os resultados agrupados por tipo.',
            'can_do' => [
                'Buscar por número, nome, código ou palavra.',
                'Ver os resultados agrupados por tipo.',
                'Abrir o item que você procura.',
            ],
            'steps' => [
                'Digite pelo menos duas ou três letras ou um número.',
                'Veja os grupos: editais, orçamentos, fornecedores e outros.',
                'Clique no resultado para abrir.',
            ],
            'tips' => [
                'Se não achar, tente só uma parte do nome ou do número.',
            ],
        ],
        'notifications' => [
            'title' => 'Notificações',
            'about' => 'O histórico de avisos do sistema: sessões se aproximando, orçamentos sem resposta, documentos vencendo e outros alertas. Os não lidos aparecem destacados.',
            'can_do' => [
                'Filtrar os avisos por tipo.',
                'Marcar um aviso como lido ou não lido.',
                'Abrir o item que gerou o aviso.',
            ],
            'steps' => [
                'Comece pelos não lidos, que estão destacados.',
                'Clique no aviso para ir ao item e resolver.',
                'Marque como lido o que já resolveu, para a lista ficar limpa.',
            ],
        ],
        'account_alerts' => [
            'title' => 'Meus alertas',
            'about' => 'Escolha quais avisos você quer receber por e-mail e no celular. Você decide só o que importa para você, sem receber tudo.',
            'can_do' => [
                'Ligar ou desligar o resumo por e-mail.',
                'Escolher os tipos de aviso que quer receber.',
                'Ativar as notificações no celular, quando o navegador permitir.',
            ],
            'steps' => [
                'Ligue o resumo por e-mail se quiser receber um resumo periódico.',
                'Marque os tipos de aviso que quer receber.',
                'Clique em salvar. Para o celular, aceite a permissão do navegador quando ela aparecer.',
            ],
        ],
    ],
];
