# ADR-0031: Dashboard modular e personalizável

- **Status:** Proposta
- **Data:** 2027-01-02

## Contexto

O painel atual (M6a, ADR-0012 e ADR-0022) é uma tela fixa: seis cartões de atenção, alertas e a seção de análises de faturamento. O Jef pediu um dashboard no padrão de produtos como Linear, Monday, ClickUp, Notion e Stripe: widgets independentes, layouts salvos por usuário, vários dashboards por finalidade, filtros globais e interação com os dados. O pedido também exige que nada seja simulado: cada widget precisa ler dados reais da empresa, respeitando permissões e isolamento (ADR-0003).

Restrições que já valem: sem serviços externos nem biblioteca de gráficos de terceiros (ADR-0014; CSP `style-src 'self'`), Alpine.js com `@alpinejs/csp`, regras de negócio no servidor, responsivo em 390, 768 e 1440 px (ADR-0009), filtros recolhíveis no celular com contador (regra do Jef, 2026-12-28).

### O que os dados do EHDA já permitem

| Área | Fonte real | Exemplos de widget |
|---|---|---|
| Editais | `tenders`, `tender_items`, resultado por item (ADR-0010) | Editais por status, sessões da semana, aproveitamento |
| Órgãos | `public_bodies` | Ranking de órgãos por participação |
| Orçamentos | `quotes` (ADR-0008) | Orçamentos pendentes, respondidos, por data de solicitação |
| Pós-venda | `commitment_notes`, `invoices`, `invoice_items`, `purchases` | Faturado, empenhado, a faturar, entregas no prazo |
| Atividades | `kanban_cards`, `kanban_activities`, `kanban_subtasks` (ADR-0030) | Atividades total, concluídas, pendentes, atrasadas, por responsável |
| Pessoas | `users`, perfis (ADR-0012) | Produtividade individual e da equipe (atividades concluídas por pessoa) |
| Avisos | alertas do painel atual | Lista de atenção |

Não há modelo de metas nem de produtividade por tempo. "Indicadores de metas", "produtividade" em horas e "indicadores financeiros de margem" ficam fora até existir a fonte (ver Alternativas).

## Decisão

1. **Dashboards salvos por usuário.** Nova tabela `dashboards` (id UUID, `company_id`, `user_id`, nome, tipo de finalidade, se é o padrão do usuário, `is_shared`, timestamps) e `dashboard_widgets` (id UUID, `dashboard_id`, tipo do widget, posição e tamanho em grade, configuração JSON validada por widget, filtros próprios, período, ordem). Ambas usam `BelongsToCompany`; toda rota tem policy; recurso de outra empresa responde 404.
2. **Biblioteca de widgets com catálogo fechado.** Cada widget é uma classe PHP registrada, com: fonte de dados, permissão exigida (ADR-0012), período suportado, opções de exportação e query otimizada. Widget sem fonte real não entra no catálogo. O front só renderiza o que o servidor devolve.
3. **Layout em grade de 12 colunas**, com arrastar e soltar e redimensionar por teclado e toque. Sem biblioteca externa de drag and drop: Alpine.js com eventos de ponteiro nativos. No celular o layout vira uma coluna, na ordem salva.
4. **Carregamento por widget.** Cada widget é carregado pelo seu próprio endpoint JSON (`GET` com o id do widget e os filtros), com skeleton, estado vazio e erro isolado. A atualização automática é um intervalo por widget, configurável.
5. **Filtros globais e por widget.** Barra global com os períodos da spec (hoje até este ano e personalizado) e filtros de empresa, departamento, responsável, status e prioridade quando o widget tiver essa dimensão. Filtros globais só afetam widgets compatíveis. Painel recolhível no celular com contador.
6. **Permissões no servidor.** Widget sem "Ver" no módulo de origem some do catálogo do usuário e não responde aos dados. Gestores e colaboradores veem apenas a sua equipe ou as suas atividades, conforme o perfil. Valores de compra continuam exigindo "Margens e valores financeiros".
7. **Compartilhamento.** Um dashboard pode ser compartilhado com usuários da mesma empresa, em modo de leitura. Quem recebe vê os dados pelas próprias permissões, nunca pelas de quem compartilhou.
8. **Preferências** (tema, densidade, cor de destaque, dashboard inicial, atualização automática) em `settings` por usuário, como já é feito em Configurações.
9. **Exportação.** Impressão com CSS de impressão e exportação de dados em CSV/XLSX por widget. PDF e PNG ficam para uma fase própria, porque exigem geração de arquivo no servidor sem dependência externa; isso precisa de avaliação antes de prometer.
10. **Histórico e restauração.** Cada alteração de layout grava uma versão; "restaurar layout original" volta ao padrão do modelo.

## Fases propostas

- **Fase 1 (MVP):** tabelas de dashboards e widgets, um dashboard padrão por perfil, catálogo com KPIs de editais, orçamentos e atividades, filtro de período global, layout fixo em grade com redimensionar e ordenar por botões, estados vazio, erro e skeleton, permissões e isolamento, responsivo 390/768/1440.
- **Fase 2:** arrastar e soltar, múltiplos dashboards (criar, renomear, duplicar, excluir, definir padrão), modelos prontos por finalidade (Executivo, Operacional, Financeiro, Produtividade, Equipe), central de preferências.
- **Fase 3:** drill down (clique no KPI abre a lista filtrada), compartilhamento, histórico de alterações, exportação CSV e impressão.
- **Fase 4 (avaliar antes):** PDF, PNG, tempo real, alertas configuráveis por widget, insights automáticos com a base de comparação de períodos.

## Alternativas consideradas

- **Biblioteca pronta de dashboard (GridStack, Chart.js etc.):** acelera o arrastar e os gráficos, mas cria dependência de script de terceiros, o que a CSP e o ADR-0014 proíbem, ou exige hospedar o código localmente com revisão de licença. Fica para decisão posterior, por ADR próprio.
- **Manter o painel fixo e só acrescentar cartões:** atende o pedido de forma parcial e não cumpre a personalização por usuário.
- **Gráficos em SVG no servidor (como em ADR-0022):** escolha desta proposta para as fases iniciais; suficiente para barras, linhas e rosca simples.
- **Implementar tudo de uma vez:** descartado. O pedido tem mais de 100 itens, e várias fontes não existem hoje (metas, produtividade por horas, margens por período).

## Consequências

- Nova migração com duas tabelas e versões de layout; reversível.
- Cada widget tem teste de isolamento empresa A × empresa B e teste de permissão por módulo; o número de consultas por widget é constante.
- O painel atual (M6a e ADR-0022) continua funcionando como widget "Resumo" do catálogo, para não perder o que já existe.
- Fica como não feito, até ADR próprio: PDF, PNG, tempo real, metas e margens por período.
- Precisa de decisão do Jef sobre a ordem das fases e a aprovação deste ADR antes de qualquer código (regra 4 do CLAUDE.md).
