# ADR-0017: Planos e limites por assinatura (manual até o Stripe)

- **Status:** Aceita
- **Data:** 2026-12-07 (decisões de Jef de 04/12 a 07/12; mantida em 09/12)

## Contexto

O EHDA vai vender para empresas que atendem órgãos públicos. A cobrança automática (Stripe) está pausada (ADR-0018), mas as vendas precisam acontecer antes disso. O plano precisa limitar capacidade sem tirar funcionalidade, para que o plano mais barato continue útil.

## Decisão

- **Quatro planos:** Silver (1 usuário, sem upload, sem e-mail), Gold (5 usuários, 500 MB, resumo semanal), Diamond (15 usuários, 2 GB, resumo diário) e IA (Diamond mais o MCP).
- **Capacidade, não funcionalidade:** todos os módulos existem em todos os planos.
- **Preços (R$/mês):** Silver 49, Gold 79, Diamond 99, IA 159. Ciclos: trimestral com 5% de desconto, semestral com 10%, anual com 2 meses grátis.
- **Teste grátis:** 1 mês no Diamond, sem cartão, um por CNPJ; no fim cai para Silver.
- **Plano obrigatório na criação** da empresa, sem padrão. A assinatura nasce `manual`. O admin da plataforma pode subir o plano, nunca descer.
- **Sem cortesia.** O plano vem da assinatura. As empresas de hoje são Diamond legado, sem cobrança, e não podem ser rebaixadas.
- **Downgrade não apaga nada.** Arquivos continuam visíveis e baixáveis, e usuários extras continuam entrando. O plano novo só impede criar mais.
- **Atraso (`past_due`):** 10 dias corridos. Durante o atraso, CSV e MCP ficam bloqueados; o resto funciona. No 11.º dia a empresa é suspensa pelo mecanismo do /admin. Nada é apagado.
- **Aplicação:** um único ponto de verdade, `PlanFeatures`, lendo `config/plans.php`. A checagem é no servidor, nos serviços.

## Alternativas consideradas

- **Funcionalidades diferentes por plano:** rejeitada. O plano mais barato perderia o valor do sistema.
- **Cortesia manual sem cobrança:** rejeitada. Plano deve vir da assinatura, senão a regra de cobrança fica sem lastro.
- **Rebaixar por falta de pagamento:** rejeitada. A ferramenta é a suspensão, que não apaga dados e reverte ao reativar.

## Consequências

- Nova tabela `subscriptions` (uma linha corrente por empresa) com histórico de trocas, auditado.
- Testes de limite em todo ponto de upload e de criação de usuário. Teste de arquitetura para garantir que nenhum upload escapa do `PlanFeatures`.
- Toda cobrança automática depende do ADR-0018.
