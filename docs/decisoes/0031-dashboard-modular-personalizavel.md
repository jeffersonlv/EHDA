# ADR-0031: Dashboard modular e personalizável por usuário

- **Status:** Aceita (aprovada pelo Jef em 02/01/2027; implementada nas fases 1 a 3)
- **Data:** 2027-01-02

## Contexto

O painel atual (M6a, ADR-0012 e ADR-0022) é uma tela fixa: seis cartões de atenção, alertas e a seção de análises de faturamento. O Jef pediu um dashboard modular, com widgets que cada usuário pode adicionar, remover, ocultar, redimensionar e mover, no padrão de produtos como Linear, Monday, ClickUp, Notion e Stripe. Todo widget precisa ler dados reais da empresa, respeitando permissões e isolamento (ADR-0003). Nada é simulado.

Restrições que já valem: sem serviços externos nem biblioteca de gráficos de terceiros (ADR-0014; CSP `style-src 'self'`), Alpine.js com `@alpinejs/csp`, regras de negócio no servidor, responsivo em 390, 768 e 1440 px (ADR-0009), filtros recolhíveis no celular com contador (regra do Jef, 2026-12-28).

### O que os dados do EHDA já permitem

| Área | Fonte real | Exemplos de widget |
|---|---|---|
| Editais | `tenders`, `tender_items`, resultado por item (ADR-0010) | Editais por status, sessões da semana, aproveitamento |
| Órgãos | `public_bodies` | Ranking de órgãos por participação |
| Orçamentos | `quotes` (ADR-0008) | Orçamentos pendentes e respondidos |
| Pós-venda | `commitment_notes`, `invoices`, `invoice_items`, `purchases` | Faturado, empenhado, a faturar, entregas no prazo |
| Atividades | `kanban_cards`, `kanban_activities`, `kanban_subtasks` (ADR-0030) | Atividades concluídas, pendentes e atrasadas |
| Pessoas | `users`, perfis (ADR-0012) | Atividades concluídas por pessoa, na equipe |
| Avisos | alertas do painel atual | Lista de atenção |

Não há modelo de metas nem de produtividade em horas. Esses itens ficam fora até existir fonte de dados.

## Decisão

1. **Um dashboard por usuário.** Não há múltiplos dashboards, nem compartilhamento entre usuários, nem "dashboard padrão". Cada usuário da empresa tem o seu próprio layout.
2. **Layout salvo por usuário.** Tabela `dashboard_widgets` com `company_id`, `user_id`, tipo do widget, posição e tamanho numa grade de 12 colunas, configuração JSON validada por widget e filtros próprios. Ambas as tabelas usam `BelongsToCompany`; toda rota tem policy; recurso de outra empresa responde 404.
3. **Catálogo fechado de widgets.** Cada widget é uma classe PHP registrada, com fonte de dados, permissão exigida (ADR-0012), períodos suportados e query otimizada. Widget sem fonte real não entra no catálogo. O front só renderiza o que o servidor devolve.
4. **Montagem pelo próprio usuário.** O usuário adiciona, remove, oculta, redimensiona e reordena widgets. Na Fase 1 isso é feito por menu e botões; arrastar e soltar entra na Fase 2. Um widget só aparece no catálogo de quem tem "Ver" no módulo de origem.
5. **Layout inicial por perfil.** Na primeira visita, o sistema monta um layout padrão conforme o perfil (administrador, gestor ou colaborador) e o usuário pode mudar a partir dele. "Restaurar layout original" volta a esse padrão.
6. **Carregamento por widget.** Cada widget carrega pelo seu próprio endpoint JSON, com skeleton, estado vazio e erro isolados. A atualização automática é um intervalo por widget, configurável.
7. **Filtros globais e por widget.** Barra global com os períodos da spec (hoje até este ano e personalizado) e os filtros de empresa, departamento, responsável, status e prioridade quando o widget tiver essa dimensão. Filtros globais só afetam os widgets compatíveis. Painel recolhível no celular, com contador.
8. **Permissões no servidor.** Widget sem "Ver" no módulo de origem não responde dados. Gestor vê a sua equipe; colaborador vê as próprias atividades e pendências. Valores de compra continuam exigindo "Margens e valores financeiros".
9. **Preferências** (tema, densidade, cor de destaque, atualização automática) em `settings` por usuário, como já é feito em Configurações.
10. **Histórico de alterações.** Cada mudança de layout grava uma versão numa tabela de histórico, com limite de 20 versões por usuário. Restaurar uma versão anterior é uma ação do próprio usuário.
11. **Exportação.** Impressão com CSS de impressão e exportação CSV por widget. PDF e PNG ficam para uma fase própria, sujeita a avaliação.

## Fases propostas

- **Fase 1 (MVP):** tabela de widgets por usuário, catálogo com KPIs de editais, orçamentos e atividades, layout inicial por perfil, adicionar, remover, ocultar, redimensionar e reordenar por botões, filtro de período global, estados vazio, erro e skeleton, permissões e isolamento, responsivo 390/768/1440.
- **Fase 2:** arrastar e soltar no desktop e no tablet, modelos prontos de layout (Executivo, Operacional, Financeiro, Produtividade, Equipe) que o usuário aplica ao próprio dashboard, histórico de versões com restauração, central de preferências.
- **Fase 3:** drill down (clique no KPI abre a lista filtrada), exportação CSV e impressão.
- **Fase 4 (avaliar antes):** PDF, PNG, tempo real, alertas configuráveis por widget, insights automáticos com comparação de períodos.

## Alternativas consideradas

- **Múltiplos dashboards por usuário, com compartilhamento:** mais flexível, mas dobra tabelas, telas e testes de permissão. Descartado a pedido do Jef, que preferiu um dashboard por pessoa.
- **Biblioteca pronta de dashboard (GridStack, Chart.js etc.):** acelera o arrastar, mas cria dependência de script de terceiros, o que a CSP e o ADR-0014 proíbem. Fica para decisão posterior, por ADR próprio.
- **Manter o painel fixo e só acrescentar cartões:** não cumpre a montagem pelo usuário.
- **Gráficos em SVG no servidor (como em ADR-0022):** escolha para as fases iniciais; basta para barras, linhas e rosca simples.
- **Implementar tudo de uma vez:** descartado. Há mais de 100 itens no pedido, e várias fontes não existem hoje.

## Consequências

- Nova migração com duas tabelas (widgets e histórico), reversível.
- Cada widget tem teste de isolamento empresa A × empresa B e teste de permissão por módulo; o número de consultas por widget é constante.
- O painel atual (M6a e ADR-0022) continua como widget "Resumo" do catálogo, para não perder o que já existe.
- Fica fora até ADR próprio: PDF, PNG, tempo real, metas, produtividade em horas e margens por período.
- Precisa de aprovação do Jef antes de qualquer código (regra 4 do CLAUDE.md).
