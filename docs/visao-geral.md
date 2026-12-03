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
1. Órgão público: nome (a UASG é informada em cada edital).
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

## Decisões tomadas em 27/11/2026

As suposições D1–D10 foram decididas. Detalhes em `decisoes/`.

| # | Decisão | ADR |
|---|---|---|
| D1 | Resultado **por item** do edital; status do edital derivado dos itens; pós-venda com ao menos um item vencido. | 0010 |
| D2–D4, D7, D9 | Suposições de UX aprovadas como estão. | 0013 |
| D5, D10 | Orçamento em tabela única; um orçamento por fornecedor. | 0008 |
| D6 | Fórmula da calculadora aprovada e exibida na tela como referência. | 0007 |
| D8 | A empresa cria os próprios perfis (padrão: Admin, Gestor, Operador); permissões por módulo com Ver, Criar, Editar, Excluir e Exportar; ajuste individual por usuário que permite ou nega; só o Admin gerencia. | 0012 |

Ainda em aberto: domínio de produção (P3 do plano do M0).

## Próximos passos

1. Identidade visual: trocar o azul do sistema (#1F4FD1 e variações) pelo verde no tom do Palmeiras, a pedido do cliente. Só a cor: sem escudo, nome ou outros elementos da marca do clube. Conferir contraste dos textos. (Agendado para depois.)
2. Desenvolvimento por módulos com agentes especializados, conforme `SPEC.md` e ADR-0015.
