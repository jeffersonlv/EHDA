# A06 — Financeiro da plataforma (área Admin): assinaturas, histórico e projeção

**Status:** entregue, no main (registro do projeto, 09/12/2026). O escopo abaixo é o aprovado por Jef em 08/12/2026. Inclui projeção de caixa por renovação e atraso como evento próprio. Com o A04b pausado, os números vêm das assinaturas manuais; os dados automáticos do Stripe entram quando o A04b for implementado (ADR-0018).

## 1. Objetivo
Na área do admin da plataforma, uma seção **Financeiro** calculada a partir das assinaturas: quanto entra por mês, de quais planos e ciclos, quem entrou e saiu, quanto está em risco e quanto se espera faturar nos próximos meses.

**Quem vê:** somente o admin da plataforma. É informação **agregada da nossa receita**; nenhum dado de conteúdo de cliente aparece (editais, fornecedores, preços). Cliente nunca vê nada daqui.

## 2. O que o dashboard mostra
**Cartões do topo (mês corrente):** MRR (receita mensal recorrente), ARR (MRR × 12), assinaturas ativas, em teste, em atraso (`past_due`), ticket médio por empresa.

**Histórico (gráficos, 12 meses por padrão, filtro de período):**
- MRR mês a mês, empilhado por plano.
- Movimento do MRR: **novo**, **expansão** (subiu de plano), **contração** (desceu, só por escolha do cliente), **cancelamento** (churn).
- Empresas ativas por plano e por ciclo.
- Faturamento **realizado** (pagamentos recebidos) por mês, separado de MRR: um anual pago de uma vez entra no realizado inteiro no mês e no MRR em 1/12 por mês.
- Conversão do teste grátis: testes iniciados, convertidos, caídos para Silver.
- Churn mensal (% de empresas e % de MRR).

**Em risco:** lista das empresas em `past_due` com dias de atraso, valor e plano; soma do MRR em risco; suspensas no mês.

**Projeção (próximos 12 meses), três cenários:**
- **Contratado:** só o que já está garantido (renovações agendadas dos ciclos pagos, sem churn nem vendas novas).
- **Base:** contratado + churn histórico médio dos últimos 6 meses + conversão de testes em andamento pela taxa histórica.
- **Otimista/conservador:** o admin ajusta duas premissas na tela (churn mensal e novas assinaturas por mês) e vê o efeito. As premissas ficam visíveis ao lado do gráfico; nada de número sem explicação.
- Projeção do **caixa** (quando cada anual/semestral renova) separada da projeção de **MRR**.

**Resultado líquido (decisão 3):** abaixo do faturamento realizado, a cascata **bruto → taxas de pagamento (Stripe) → imposto → saídas lançadas → resultado líquido**, por mês, com o mesmo gráfico no histórico e na projeção. Há um filtro por categoria de saída e um subtotal "antes de investimentos" e "caixa depois de investimentos".

**Saídas da empresa (nova tela "Saídas"):** o admin lança manualmente o que sai: **imposto, investimento, compra** e **outros** (a taxa do Stripe entra sozinha, não é lançada). Cada saída tem data, categoria, descrição, valor e recorrência (única, mensal ou anual, com data final opcional). **Imposto** também pode ser uma **alíquota sobre o faturamento realizado** (ex.: Simples), com vigência a partir de uma data, calculada automaticamente.

**Tabela de assinaturas:** empresa, plano, ciclo, valor, origem (`stripe` ou `manual`), situação, início, próxima cobrança. Exporta CSV (só o admin da plataforma).

## 3. Dados necessários (o que falta hoje no A04)
O A04 guarda só o **estado atual** da assinatura. Histórico e projeção exigem **registro de eventos**:
- `subscriptions` ganha `amount_cents` (valor do ciclo contratado, já com desconto), `billing_cycle` (`monthly|quarterly|semiannual|annual`) e `currency` (`BRL`). Para `source=manual` o admin informa o **valor acordado** na criação (RA35 passa a pedir plano **e** valor e ciclo).
- Nova tabela **`subscription_events`** (somente inclusão, nunca editada): `id`, `subscription_id`, `company_id`, `type` (`started`, `trial_started`, `trial_converted`, `trial_ended`, `upgraded`, `downgraded`, `renewed`, `payment_succeeded`, `payment_failed`, `past_due`, `suspended`, `reactivated`, `canceled`), `plan`, `cycle`, `amount_cents`, `mrr_cents` (valor mensalizado no momento), `occurred_at`, `source`, `stripe_event_id` (único, garante idempotência).
- Nova tabela **`platform_payments`**: pagamentos recebidos (`amount_cents`, `fee_cents` taxa Stripe quando houver, `net_cents`, `paid_at`, `period_start/end`, `stripe_invoice_id`).
- **Legado (decisão 1):** das duas empresas de hoje (Diamond), **uma passa a pagar** (assinatura `manual` com valor, ciclo e data de início definidos pelo admin) e **outra fica sem cobrança**: assinatura `manual` com `billing_mode=exempt`, `amount_cents=0` e um motivo registrado. Até o admin definir, as duas nascem como `exempt`. Nenhuma é rebaixada (RA39 segue valendo). A isenta aparece numa linha própria "sem cobrança" e não entra no MRR.
- Nova tabela **`platform_expenses`** (saídas): `id`, `category` (`tax|investment|purchase|other`), `description`, `amount_cents`, `incurred_on`, `recurrence` (`once|monthly|annual`), `recurs_until` (opcional), `created_by`, `adjusts_expense_id` (para estornos/ajustes). Somente inclusão; correção por lançamento de ajuste.
- Nova tabela **`platform_tax_rules`**: `rate_bp` (alíquota em pontos-base sobre o realizado), `effective_from`, `created_by`. A vigente num mês é a de `effective_from` mais recente até aquele mês.
- **Reconstrução:** se o Stripe e nosso banco divergirem, um comando `ehda:finance-reconcile` compara e aponta diferenças (não corrige sozinho).

## 4. Regras normativas
- **RF1** — Dinheiro em centavos inteiros, moeda BRL; nunca float. Valor mensalizado: `mrr = roundDiv(amount_cents, meses_do_ciclo)` (meio para cima), com teste de fixture.
- **RF2** — MRR do mês = soma do `mrr_cents` das assinaturas **ativas no último dia** do mês, excluindo `trialing`, `canceled`, suspensas e legado sem cobrança. `past_due` dentro da tolerância conta no MRR e também aparece em "em risco".
- **RF3** — Teste grátis não entra no MRR; entra em "em teste" e na projeção base pela taxa de conversão.
- **RF4** — Movimento do MRR: novo = primeira cobrança; expansão/contração = diferença de `mrr_cents` entre eventos de troca; churn = cancelamento ou suspensão definitiva. A soma dos movimentos tem de fechar com a variação do MRR (teste de conciliação).
- **RF5** — Faturamento realizado vem de `platform_payments` (dinheiro que entrou), não de MRR. Bruto, taxa e líquido aparecem separados.
- **RF6** — Histórico nasce de `subscription_events`: um mês fechado **não muda** depois (fotografia mensal em `finance_snapshots`, gravada no dia 1 pelo agendador, idempotente). Correção só por evento novo, nunca editando o passado.
- **RF7** — Projeção é determinística: mesma entrada (eventos + premissas) gera o mesmo resultado. Premissas e data de cálculo ficam gravadas junto.
- **RF8** — Acesso só do admin da plataforma, rota própria, auditoria de acesso e de exportação; nenhuma consulta do dashboard toca tabelas de conteúdo das empresas.
- **RF9** — Assinatura manual entra nos números com a marca `manual`; o dashboard permite filtrar "só Stripe" para comparar com o extrato do Stripe.
- **RF10** — Moeda única: **R$**. Sem conversão e sem EUR (decisão 2).
- **RF11** — Resultado líquido do mês = realizado bruto − taxas de pagamento − imposto por alíquota − saídas lançadas do mês (incluindo as recorrentes que caem no mês). Cada parcela aparece separada; o líquido nunca é mostrado sozinho.
- **RF12** — Imposto por alíquota: `roundDiv(realizado_bruto × rate_bp, 10000)` sobre o realizado do mês, com a alíquota vigente naquele mês. Imposto lançado à mão e por alíquota podem coexistir, e a tela avisa quando houver os dois para evitar contar em dobro.
- **RF13** — Saída recorrente gera uma ocorrência por mês (ou por ano) a partir de `incurred_on` até `recurs_until`; mês fechado não muda: correção por lançamento de ajuste com `adjusts_expense_id`, nunca editando ou apagando (mesma regra do RF6; a fotografia mensal passa a incluir as saídas).
- **RF14** — A projeção líquida aplica a alíquota vigente e as recorrências futuras às receitas projetadas; saídas únicas futuras só entram se já lançadas.
- **RF15** — Alertas (decisão 4): churn e atraso acima do limite geram **registro em log** no canal `finance-alerts` e um item na tela "Em risco", **sem e-mail**. Chave de configuração `FINANCE_ALERTS_MAIL=false` (padrão); quando o Jef ligar, informa o destinatário e os mesmos alertas passam a sair por e-mail, com limite de um por dia por tipo. Limites em `config/finance.php`.

## 5. Decisões do Jef (08/12/2026)
1. **Legado:** uma das duas empresas atuais passa a pagar; a outra fica **sem cobrança**, sem rebaixar nenhuma (ver item 3).
2. **Moeda:** só R$.
3. **Líquido:** quer ver o líquido, com opção de lançar saídas (imposto, investimento, compras). Imposto por alíquota e lançamentos manuais (RF11–RF13).
4. **Alertas:** sem e-mail por enquanto, em modo log; Jef habilita quando quiser (RF15).

**Ainda em aberto (não bloqueia):** qual alíquota usar como padrão e a partir de quando (Simples/NF de serviço); sugiro confirmar com o contador antes de lançar a primeira regra.

## 6. Testes obrigatórios
**Fixture independente** (`tests/Fixtures/finance-cases.json`, gerada pelo diretor com Python; grupos `mrr_normalization`, `mrr_movements`, `churn_rates`, `projection`):
1. Mensalização por ciclo (49, 140/3, 265/6, 490/12 etc.) com arredondamento meio para cima.
2. MRR de um mês com mistura de planos, ciclos, teste, `past_due`, suspensa, manual e legado.
3. Movimentos (novo, expansão, contração, churn) fecham exatamente com a variação do MRR.
4. Anual pago em janeiro: realizado inteiro em janeiro, MRR 1/12 em cada mês.
5. Churn % por empresas e por MRR; mês sem base (divisão por zero) devolve 0, sem erro.
6. Projeção contratado/base/ajustada reproduz os valores da fixture; mesma entrada, mesmo resultado.
6a. Resultado líquido (grupo `net_result`): bruto − taxa − imposto por alíquota − saídas, com alíquota que muda no meio do período e meio-centavo arredondado para cima.
6b. Recorrência de saídas (grupo `expense_recurrence`): única, mensal com data final, anual, mês de 28/29/30/31 dias.

**Feature:**
7. Só admin da plataforma acessa; usuário de empresa recebe 404 (inclusive Admin da empresa); acesso e exportação auditados.
8. Evento do Stripe repetido (mesmo `stripe_event_id`) não duplica receita nem movimento.
9. Mês fechado não muda quando chega evento novo depois; a fotografia é gerada uma vez só.
10. Troca de plano manual e do Stripe geram os eventos certos com `source` correto.
11. Legado aparece como "sem cobrança" e não entra no MRR.
12. Filtro "só Stripe" bate com a soma dos pagamentos Stripe da fixture.
13. Nenhuma consulta do dashboard lê tabelas de conteúdo (teste de arquitetura).
14. CSV exportado tem as colunas esperadas e valores em formato pt-BR só na borda.
15. Saída lançada e ajustada: o mês fechado não muda; o ajuste aparece no mês corrente com `adjusts_expense_id`; não existe edição nem exclusão.
16. Só o admin da plataforma lança e vê saídas; usuário de empresa recebe 404; lançamentos auditados.
17. Imposto por alíquota e lançado à mão no mesmo mês mostram o aviso de possível duplicidade.
18. Legado: a empresa isenta aparece como "sem cobrança" (MRR 0), a pagante entra no MRR com o valor definido, e nenhuma tentativa de alteração a rebaixa.
19. Alertas: com `FINANCE_ALERTS_MAIL=false` grava só no log e não envia e-mail; com `true` envia no máximo um por dia por tipo (e-mail simulado no teste).
20. Vitest: gráficos recebem os mesmos números da fixture; estado vazio (sem assinaturas) mostra mensagem, não quebra.

## 7. Execução e estimativa
- **A06a (US$ 8-11):** tabelas de eventos, pagamentos, saídas e regras de imposto, registro dos eventos nas ações do A04a, MRR e tabela de assinaturas, cartões e gráficos de histórico, tela "Saídas", cascata do líquido, fotografia mensal.
- **A06b (US$ 5-7):** projeção em três cenários (bruta e líquida) com premissas editáveis, lista "em risco" com alertas em log, CSV, reconciliação com o Stripe (depois do A04b).
- Processo padrão: fixture do diretor, Sonnet, uma revisão, uma rodada de correção. Só começa com seu aval.
