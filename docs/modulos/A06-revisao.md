# A06 — Revisão (financeiro da plataforma)

**Data:** 10/12/2026 · **Escopo entregue:** seção Financeiro só para o admin da plataforma: MRR, ARR, assinaturas por estado, histórico (`subscription_events`), saídas (`platform_payments`, `platform_expenses`, `platform_tax_rules`), fotografia mensal (`finance_snapshots`), atraso, projeção de 12 meses, MRR por plano e por ciclo, alerta de e-mail opcional por admin. Commits: `3b8f787`, `1fcddb7`, `d4a33b2`, `666cdc7`, `ad346cf`. Plano: `A06-financeiro-admin.md`.

## Como foi revisado

Revisão feita nesta sessão por leitura do código no `main`, sem agentes separados e sem rodar a suíte.

## Conferido

- **Acesso:** as rotas `admin/financeiro` (`routes/admin.php`) estão sob o grupo `admin`, com o middleware `platform-admin`, e também `can:viewAny,Company`. Cliente não tem acesso.
- **Dinheiro:** nenhum uso de `float`, `round` ou divisão por 100 nos serviços e modelos financeiros (`app/Services/Finance`, `app/Services/Platform`, modelos de `PlanPrice`, `FinanceSnapshot`, `PlatformPayment`, `PlatformExpense`). Os valores seguem o padrão do projeto.
- **Automação:** `ehda:finance-events` roda todo dia às 00:30 (suspensão automática de assinatura manual) e `ehda:finance-snapshot` no dia 1 de cada mês às 01:00, com `withoutOverlapping`.

## Achados

Nenhum achado nos trechos lidos.

Ainda não conferido nesta revisão: a fórmula de MRR, projeção e líquido em `FinanceReport.php`, comparada com os casos do plano. Esse é o ponto principal para uma revisão de código completa.

## Pendências conhecidas

- Caixa por renovação (o plano A06 lista como pendente).
- Reconciliação com o Stripe, depois do A04b.
- Alertas por e-mail: opcionais por admin, desligados por padrão.
