# M06c: análises de faturamento no painel

**Status:** implementado (18/12/2026) · **ADR:** 0022 (Aceita) · **Permissões:** ADR-0012

## O que mostra

Seção "Análises de faturamento" abaixo da lista de atenção do painel. O período é De/Até por mês (padrão: últimos 6 meses), com atalhos de 3, 6 e 12 meses. Cada item tem um ícone "i" com a origem do dado.

| Bloco | Dado | Fonte | Exige |
|---|---|---|---|
| Faturado | soma dos itens das NFs por data de emissão | `invoice_items` × `invoices` | Resultado e pós-venda |
| Empenhado | soma dos empenhos por data de emissão | `commitment_notes` | Resultado e pós-venda |
| A faturar | empenhado − faturado (diferença simples) | os dois acima | Resultado e pós-venda |
| Aproveitamento em editais | vencidos ÷ editais com resultado informado | `tenders.status` | Editais |
| Entregas no prazo | recebidas até a data prevista ÷ recebidas | `purchases` | Resultado e pós-venda |
| Gráfico faturado por mês | faturado mensal em SVG do servidor | como Faturado | Resultado e pós-venda |
| Órgãos com mais editais | editais com sessão no período, inclusive pendentes, por órgão (top 10) | `tenders` × `public_bodies` | Editais e Órgãos públicos |
| Principais fornecedores | compras no período por fornecedor; valor = preço × quantidade + frete, ou só a quantidade sem "Margens" | `purchases` × `suppliers` | Resultado e pós-venda, Fornecedores (valor: Margens) |

## Código

- `App\Services\Dashboard\BillingAnalytics`: período (`range()`), consultas e KPIs. Uma consulta por grupo (faturado e empenhado em UNION; aproveitamento e entregas em UNION; órgãos; fornecedores).
- `App\Http\Controllers\DashboardController`: lê `de` e `ate`.
- `resources/views/components/dashboard/billing-analytics.blade.php` e `info.blade.php` (tooltip, Alpine `infoTip` em `resources/js/components.js`).
- Textos em `lang/pt_BR/dashboard.php`, chave `analytics`.

## Testes

- `tests/Feature/Dashboard/BillingAnalyticsTest.php`: período padrão, troca e corte; contagem de editais pendentes; isolamento A × B; sem Resultado e pós-venda nenhum R$; sem Margens nenhum valor de compra; soma só do período; número de consultas constante.
- `DashboardTest`: ajustado ao ADR-0022 (R$ de venda permitido na seção; valores de compra continuam proibidos; orçamento de 16 consultas).

## Fora desta entrega

- Margem bruta por período (depende das regras de tributo R9, R11 e R12).
- Medida de concorrência (número de participantes e preço vencedor).
