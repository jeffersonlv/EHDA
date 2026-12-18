# ADR-0022: Análises de faturamento dentro do painel

- **Status:** Aceita
- **Data:** 2026-12-18

## Contexto

A empresa quer ver, no painel, quanto faturou, quanto foi empenhado e em quais órgãos participou, escolhendo o período. Hoje o painel (M6a) mostra só contagens de atenção do dia e um filtro de mês que vale apenas para o cartão de empenhos. O sistema não guarda concorrentes nem preços dos rivais, então qualquer ranking de "competição" conta apenas os editais em que a empresa participou.

Restrições: isolamento por empresa (ADR-0003), visibilidade por "Ver" de cada módulo e "Margens e valores financeiros" para valores de compra (ADR-0012, M6a D4), sem serviços externos e sem biblioteca de gráficos nova (ADR-0014; CSP `style-src 'self'`).

## Decisão

1. **Seção dentro do painel atual**, abaixo dos cartões e da lista de atenção. Não há página nova.
2. **Período De/Até por mês** (`de` e `ate`, formato AAAA-MM), que substitui o mês único na seção de análises. Padrão: os últimos 6 meses até o mês corrente da empresa. Máximo de 24 meses; intervalo invertido é trocado. O filtro `mes` continua valendo só para o cartão de empenhos.
3. **Indicadores e blocos**, cada um com a sua fonte:
   - **Faturado** (soma dos itens das notas fiscais, pela data de emissão da NF) e **Empenhado** (soma dos empenhos, pela data de emissão). Exigem "Ver" em Resultado e pós-venda.
   - **A faturar**: empenhado menos faturado do período. É uma diferença simples, não um saldo por empenho.
   - **Aproveitamento em editais**: editais vencidos (`won` ou `partially_won`) sobre editais com resultado informado (`won`, `partially_won` ou `lost`), com sessão no período. Exige "Ver" em Editais.
   - **Entregas no prazo**: compras com data de compra no período e recebimento informado, com o percentual recebido até o prazo de entrega. Exige "Ver" em Resultado e pós-venda e não mostra valores.
   - **Órgãos por participação**: ranking dos órgãos pela quantidade de editais com sessão no período, incluindo os pendentes. Não há medida de concorrência. Exige "Ver" em Editais e em Órgãos públicos. Mostra os 10 primeiros.
   - **Fornecedores**: ranking de fornecedores das compras do período. Exige "Ver" em Resultado e pós-venda e em Fornecedores. Sem "Margens e valores financeiros" o ranking é por quantidade de compras e não mostra valor. Com "Margens", mostra o valor (preço unitário × quantidade + frete) e a participação.
4. **Margem bruta não entra nesta entrega.** O cálculo por período depende das regras de tributo (R9, R11 e R12) e fica para um ajuste próprio, caso seja pedido.
5. **Transparência dos dados:** cada indicador e cada item do ranking tem um ícone "i" com a origem do dado (um toque abre no celular). Uma nota no fim da seção lista as fontes e avisa quais valores estão ocultos para o perfil do usuário.
6. **Consultas constantes:** uma consulta agrupada por fonte, com o agrupamento por mês feito em PHP. O número de consultas não cresce com o volume de dados.

## Alternativas consideradas

- **Página própria "Análises":** separaria bem o conteúdo, mas o pedido foi manter tudo no painel atual.
- **Biblioteca de gráficos (Chart.js ou similar):** exigiria dependência nova e um fornecedor de script externo, o que a CSP e o ADR-0014 proíbem. As barras são SVG renderizado no servidor e a proporção dos rankings usa `<progress>`, que não precisa de estilo inline.
- **Medir concorrência (número de participantes e preço vencedor):** exigiria mudar o cadastro de edital e um ADR próprio. Ficou fora por decisão do Jef.
- **Mostrar margem bruta no painel:** conflita com a regra do M6a (nenhum valor de compra ou margem no painel). Por isso a margem fica de fora e o ranking de fornecedores só mostra valor com "Margens".

## Consequências

- Nenhuma tabela nova nem migração. As consultas leem `invoices`, `invoice_items`, `commitment_notes`, `tenders`, `public_bodies`, `purchases`, `commitment_note_items` e `suppliers`, sempre com o escopo da empresa.
- A seção aparece só se o usuário tiver "Ver" em pelo menos uma fonte. Cada bloco some sem a sua permissão, inclusive o valor em R$.
- Testes: isolamento entre empresas A e B; período inválido e intervalo invertido; visibilidade por módulo, com varredura do HTML procurando os valores de compra; número de consultas constante; "Entregas no prazo" e "Aproveitamento" calculados sobre os mesmos dados do seed.
- Responsivo em 390, 768 e 1440 px (ADR-0009): os blocos empilham no celular e as tabelas viram cards.
- **Altera o M6a em dois pontos, aprovados pelo Jef:** (1) o painel passa a mostrar valores de venda em R$ (faturado, empenhado e a faturar) para quem tem "Resultado e pós-venda", e não só no cartão de empenhos; valores de compra continuam exigindo "Margens". (2) O orçamento de consultas da página passa de 12 para 16: 12 do painel e 4 das análises (uma consulta para faturado e empenhado, uma para aproveitamento e entregas, uma para órgãos e uma para fornecedores).
- Qualquer mudança futura de "participou" (por exemplo, contar só editais com itens) exige um novo ADR.
