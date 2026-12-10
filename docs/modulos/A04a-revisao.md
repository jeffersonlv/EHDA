# A04a — Revisão (planos e limites)

**Data:** 10/12/2026 · **Escopo entregue:** planos Silver, Gold, Diamond e IA com limites de usuários, arquivos e e-mail; tabelas `subscriptions`, `subscription_events` e `plan_prices`; vencimento manual com 10 dias de carência; suspensão; vitrine "Conectar minha IA". Commits: `4c75063`, `15a2555`, `295504e`, `519328a`, `28a1c8a`, `e706aa7`. Plano: `A04-planos-e-assinatura.md`. Decisão: ADR-0017.

## Como foi revisado

Revisão feita nesta sessão por leitura do código no `main`, sem agentes separados (QA, segurança e código) e sem rodar a suíte. Os números de testes registrados nos commits e nos relatórios anteriores não foram reconferidos aqui.

## Conferido

- **Ordem de bloqueio do MCP** (`app/Services/Mcp/McpAccess.php`): token válido e dentro da audience, usuário ativo e não admin da plataforma, sem acesso de suporte aberto, empresa não suspensa, fora da carência de 10 dias, plano com IA. Cada causa devolve um código estável.
- **Carência:** `BlockExportsDuringGrace` existe e é aplicado às rotas de exportação.
- **Limites aplicados nos pontos de entrada:** upload de documentos (`DocumentStorage`), usuários (`UserService`), configurações da empresa (`CompanySettingsController`), tokens do MCP (`McpTokenController`) e resumo diário por e-mail (`DigestScheduler`).
- **Admin da plataforma** não rebaixa plano de empresa; a regra de só subir plano está em `PlanManager`, que não foi lido em detalhe nesta revisão.

## Achados

Nenhum achado bloqueante nos trechos lidos.

Ainda não conferido nesta revisão:
- Cálculo detalhado de limites de arquivo e de e-mail em `PlanService`.
- Conteúdo dos testes em `tests/Feature/Plans/`.

## Pendências conhecidas

- Testes de concorrência em MySQL: dois admins se rebaixando ao mesmo tempo e o último admin protegido por `lockForUpdate`. Ainda sem cobertura em MySQL; a suíte roda em SQLite.
- A04b (Stripe) está pausado e é o último módulo (ADR-0018). Até lá, a assinatura é manual.
