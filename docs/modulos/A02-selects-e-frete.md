# A02 — Seleção com busca em todo o sistema e frete sempre total

**Data:** 03/12/2026 · **Pedido de Jef:** "todos combo select, poder pesquisar e selecionar" e "em todo o sistema: frete é geral, não por unidade" · **Estimativa:** US$4–6 (1 dev Sonnet + revisão única + 1 rodada)

## 1. Seleção com busca (todas as listas de seleção)

- Generalizar o seletor pesquisável criado no A01 (produto do item do edital) num componente único, usado por `x-form.select` e por todos os `<select>` das telas (~30 campos em 20 telas: formulários e filtros de listas).
- Comportamento: digitar parte do texto filtra as opções (sem acento e sem diferenciar maiúsculas), setas + Enter selecionam, Esc fecha, "Nenhum resultado" quando vazio; mostra a opção escolhida; funciona no celular (390 px) e com teclado/leitor de tela (padrão ARIA combobox/listbox).
- **Aprimoramento progressivo:** o `<select>` nativo continua no HTML e é o que o formulário envia; sem JavaScript, tudo funciona como hoje. Nada muda no servidor (validação, permissões, isolamento).
- Compatível com Alpine CSP (sem `eval`), com as opções que dependem de outra (ex.: orçamento do produto escolhido) e com os modais de cadastro rápido do A01 (nova opção entra e fica selecionada).
- Listas com poucas opções fixas (ex.: resultado do item) também ganham o componente, por consistência.

## 2. Frete sempre total

- O banco já guarda frete total em orçamentos, compras e (desde o A01) simulações. Tirar das telas os valores de **frete por unidade**:
  - Calculadora: linha "(−) Custo + frete (por unidade)" vira "(−) Custo total + frete total" (valores totais na quantidade) e o bloco "Como o cálculo é feito" deixa de citar frete por unidade (`PriceResult::freightPerUnitCents` sai se não for mais usado).
  - Comparativo de orçamentos: "R$ X/un com frete" sai; fica o custo total (preço × quantidade + frete).
- Revisar todos os rótulos com "frete" (orçamento, pedido de orçamento, compra, calculadora, CSVs) para dizer "Frete total" e nenhuma conta dividir o frete pela quantidade para exibição.
- Fórmulas e fixtures não mudam (já são de frete total).
