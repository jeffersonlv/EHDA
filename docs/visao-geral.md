# EHDA — Visão geral, regras e decisões

Atualizado em 27/11/2026. As decisões formais, com contexto e alternativas, ficam em [`decisoes/`](decisoes/README.md); este documento é o resumo.

## Fluxo do sistema

**Base:** Usuário (com roles) → Cadastro de empresas → Empresa X. A empresa tem dois lados: compra e venda.

**Compra (fornecedores e orçamentos)**
1. Cadastro de fornecedor: nome, razão social, CNPJ, segmentos/produtos ofertados e **vários contatos** (nome, telefone, e-mail).
2. Produtos/serviços agrupados por segmento (ex.: Limpeza, Informática), com termo de referência (descrição e especificação).
3. Orçamento: a empresa solicita a um fornecedor para um produto, aguarda o retorno e registra a devolutiva (preço, prazo, frete, tributo, ficha técnica, PDF).
4. Calculadora de precificação: simulação para decidir se a negociação compensa.

**Venda (órgãos públicos e editais)**
1. Órgão público: UASG e unidade compradora.
2. Edital: itens/produtos, documentações, data/horário da sessão, posição, esclarecimentos e status.
3. Na data da sessão, o sistema pede a atualização do status.
4. Se venceu: nota de empenho → compra do produto no fornecedor → emissão de nota fiscal → tributo real vs. calculado → margem tributada.

## Regras decididas (confirmadas por Jef)

| # | Regra |
|---|---|
| R1 | **Atualização de status automática:** quando chega a data/horário do edital, o sistema marca o edital como "pendente de atualização" e pede ao usuário o resultado (venceu, perdeu, desclassificado, inabilitado, impugnado). |
| R2 | **Contatos do fornecedor:** 1 empresa para N contatos, para ter um leque de opções. |
| R3 | **Documentações:** mesmo cadastro com dois escopos: gerais da empresa (reutilizáveis em vários editais) e específicas de um edital. |
| R4 | **Calculadora de precificação:** ferramenta de simulação (preço, % tributo, frete, % margem) para ver se a negociação compensa. |
| R5 | **Orçamento solicitado** registra a **data de solicitação**. |
| R6 | Nota de empenho, compra e nota fiscal só existem se o edital foi vencido. |
| R7 | As telas têm que funcionar em celular, tablet e desktop **sem perder informação**, com espaçamento consistente (nenhum texto colado na borda). |

## Decisões em aberto (precisam de confirmação)

Assumidas pelo designer de UX para montar as telas. Confirmar ou corrigir antes da spec.

| # | Suposição atual | Impacto |
|---|---|---|
| D1 | **Resultado por edital inteiro, não por item.** | **Alto**: em pregão é comum vencer alguns itens e perder outros; resultado por item muda modelo de dados e pós-venda. |
| D2 | Status "Agendado" para editais antes da sessão. | Baixo |
| D3 | Edital ganha os campos "Objeto" e "Portal/local"; itens têm unidade e quantidade. | Baixo |
| D4 | Cada órgão corresponde a uma UASG (unidade compradora). | Médio |
| D5 | Solicitar orçamento a vários fornecedores cria um orçamento por fornecedor. | Médio |
| D6 | Na calculadora, "preço" = custo do fornecedor; um "preço de referência" opcional é necessário para o veredito "compensa?". | Médio |
| D7 | Contatos com telefone, celular/WhatsApp e e-mail. | Baixo |
| D8 | Roles fixas: Admin, Gestor, Operador, com matriz de permissões proposta na tela de Configurações. | Médio |
| D9 | Configurações da empresa incluem tributo padrão e dias de alerta de vencimento de documentos. | Baixo |
| D10 | Orçamento único (solicitação + devolutiva na mesma tabela). | Médio |

## Próximos passos

1. Fechar D1–D10.
2. Identidade visual: trocar o azul do sistema (#1F4FD1 e variações) pelo verde no tom do Palmeiras, a pedido do cliente. Só a cor: sem escudo, nome ou outros elementos da marca do clube. Conferir contraste dos textos. (Agendado para depois.)
3. Registro de decisões (ADRs) e spec de desenvolvimento com agentes especializados (back-end, front-end, testes funcionais, segurança, QA).
