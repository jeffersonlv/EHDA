# A06 — Financeiro da plataforma (área Admin): assinaturas, histórico e projeção

**Status:** só plano (Jef, 08/12/2026). Nada implementado. Depende do A04a (assinaturas) e, para dados automáticos, do A04b (Stripe).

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

**Tabela de assinaturas:** empresa, plano, ciclo, valor, origem (`stripe` ou `manual`), situação, início, próxima cobrança. Exporta CSV (só o admin da plataforma).

## 3. Dados necessários (o que falta hoje no A04)
O A04 guarda só o **estado atual** da assinatura. Histórico e projeção exigem **registro de eventos**:
- `subscriptions` ganha `amount_cents` (valor do ciclo contratado, já com desconto), `billing_cycle` (`monthly|quarterly|semiannual|annual`) e `currency` (`BRL`). Para `source=manual` o admin informa o **valor acordado** na criação (RA35 passa a pedir plano **e** valor e ciclo).
- Nova tabela **`subscription_events`** (somente inclusão, nunca editada): `id`, `subscription_id`, `company_id`, `type` (`started`, `trial_started`, `trial_converted`, `trial_ended`, `upgraded`, `downgraded`, `renewed`, `payment_succeeded`, `payment_failed`, `past_due`, `suspended`, `reactivated`, `canceled`), `plan`, `cycle`, `amount_cents`, `mrr_cents` (valor mensalizado no momento), `occurred_at`, `source`, `stripe_event_id` (único, garante idempotência).
- Nova tabela **`platform_payments`**: pagamentos recebidos (`amount_cents`, `fee_cents` taxa Stripe quando houver, `net_cents`, `paid_at`, `period_start/end`, `stripe_invoice_id`).
- **Legado:** empresas de hoje (Diamond sem cobrança) entram com `mrr_cents=0` e a marca "sem cobrança". Aparecem numa linha própria, para não inflar nem esconder a receita.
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
- **RF10** — Impostos (Simples/NF de serviço) **não** são calculados aqui na v1; o dashboard mostra bruto e líquido de taxa do Stripe. Tributo fica para decisão com contador (item 5).

## 5. Perguntas abertas para o Jef
1. As empresas de hoje (legado Diamond) vão pagar? Se sim, a partir de quando e com que valor; até lá ficam como "sem cobrança".
2. Prefere ver a projeção só em BRL ou também em EUR (você mora na Irlanda e a conta Stripe pode liquidar em EUR)?
3. Quer o líquido depois de imposto? Exige alíquota (Simples) informada por você ou pelo contador; sugiro deixar para uma segunda fase.
4. Alerta por e-mail ao admin da plataforma quando churn ou atraso passar de um limite?

## 6. Testes obrigatórios
**Fixture independente** (`tests/Fixtures/finance-cases.json`, gerada pelo diretor com Python; grupos `mrr_normalization`, `mrr_movements`, `churn_rates`, `projection`):
1. Mensalização por ciclo (49, 140/3, 265/6, 490/12 etc.) com arredondamento meio para cima.
2. MRR de um mês com mistura de planos, ciclos, teste, `past_due`, suspensa, manual e legado.
3. Movimentos (novo, expansão, contração, churn) fecham exatamente com a variação do MRR.
4. Anual pago em janeiro: realizado inteiro em janeiro, MRR 1/12 em cada mês.
5. Churn % por empresas e por MRR; mês sem base (divisão por zero) devolve 0, sem erro.
6. Projeção contratado/base/ajustada reproduz os valores da fixture; mesma entrada, mesmo resultado.

**Feature:**
7. Só admin da plataforma acessa; usuário de empresa recebe 404 (inclusive Admin da empresa); acesso e exportação auditados.
8. Evento do Stripe repetido (mesmo `stripe_event_id`) não duplica receita nem movimento.
9. Mês fechado não muda quando chega evento novo depois; a fotografia é gerada uma vez só.
10. Troca de plano manual e do Stripe geram os eventos certos com `source` correto.
11. Legado aparece como "sem cobrança" e não entra no MRR.
12. Filtro "só Stripe" bate com a soma dos pagamentos Stripe da fixture.
13. Nenhuma consulta do dashboard lê tabelas de conteúdo (teste de arquitetura).
14. CSV exportado tem as colunas esperadas e valores em formato pt-BR só na borda.
15. Vitest: gráficos recebem os mesmos números da fixture; estado vazio (sem assinaturas) mostra mensagem, não quebra.

## 7. Execução e estimativa
- **A06a (US$ 6-9):** tabelas de eventos e pagamentos, registro dos eventos nas ações de A04a, MRR e tabela de assinaturas, cartões e gráficos de histórico, fotografia mensal.
- **A06b (US$ 4-6):** projeção em três cenários com premissas editáveis, lista "em risco", CSV, reconciliação com o Stripe (depois do A04b).
- Processo padrão: fixture do diretor, Sonnet, uma revisão, uma rodada de correção. Só começa com seu aval.
