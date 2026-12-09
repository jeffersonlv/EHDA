<?php

/*
| Exemplos de prompt mostrados na tela "Conectar minha IA" (A04c §3b). Textos genéricos, sem dados reais.
| "needs" é a ferramenta exigida; o exemplo só aparece para quem tem a permissão dela.
| "needs" = Module::value.action (ex.: "tenders.view") ou "" para nenhuma.
*/
return [
    'groups' => [
        'routine' => [
            ['text' => 'Quais editais vencem esta semana e ainda não têm orçamento?', 'needs' => 'tenders.view'],
        ],
        'tenders' => [
            ['text' => 'Liste os editais abertos do órgão X por prazo.', 'needs' => 'tenders.view'],
            ['text' => 'Quais itens do edital Y estão sem orçamento?', 'needs' => 'tenders.view'],
        ],
        'suppliers' => [
            ['text' => 'Liste os fornecedores ativos e os respectivos contatos.', 'needs' => 'suppliers.view'],
            ['text' => 'Quais pedidos de orçamento estão sem resposta há mais de 3 dias?', 'needs' => 'quotes.view'],
        ],
        'calculator' => [
            ['text' => 'Se o custo é R$ 80, o frete total é R$ 150 para 200 unidades e quero 12% de margem, qual o preço final?', 'needs' => 'calculator.view'],
        ],
        'margins' => [
            ['text' => 'Qual a margem do pós-venda do edital X?', 'needs' => 'financials.view'],
        ],
        'writes' => [
            ['text' => 'Cadastre o fornecedor ABC com este CNPJ e contato. A IA mostra a prévia antes de gravar.', 'needs' => 'suppliers.create'],
            ['text' => 'Registre a resposta do orçamento X com preço 11,80. A IA mostra a prévia antes de gravar.', 'needs' => 'quotes.update'],
        ],
    ],
];
