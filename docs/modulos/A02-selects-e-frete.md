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

## Implementação (03/12/2026)

**Seleção com busca**
- Um único componente: a diretiva Alpine CSP `x-picker` (`selectPicker` em `resources/js/components.js`, registrada em `app.js`), sem `eval`. O seletor do A01 (`productPicker`, markup e chaves de tradução) foi removido. A diretiva não cria escopo, então `x-ref`, `x-on` e `x-data` que já estavam no `<select>` seguem valendo.
- Aprimoramento progressivo: o `<select>` nativo continua no HTML e é o que o formulário envia; com JS ele sai da tela (`sr-only`, fora da ordem de tabulação) e entra um campo com lista (`role=combobox`/`listbox`, `aria-activedescendant`, `aria-expanded`). `required` inválido leva o foco ao campo; `select.focus()` também. Sem JS nada muda.
- Filtro sem acento e sem caixa sobre o texto da opção, `data-meta` (2ª linha, ex.: tipo · segmento do produto) e o nome do `<optgroup>`. Setas, Home/End, Enter, Esc e Tab; opções `disabled` aparecem esmaecidas e são puladas; placeholder vira o placeholder do campo (sem opção vazia escolhível quando `required`); em filtros opcionais "Todos…" é uma escolha normal e limpar o campo volta a ela; "Nenhum resultado" (`app.picker.empty`) quando vazio; 100 opções por vez com aviso "refine a busca" (`app.picker.more`). Lista com `position: fixed` (não é cortada por tabelas/cards) e vira para cima se faltar espaço; funciona a 390 px.
- Escolher dispara `input` e `change` no `<select>` (filtros com envio automático, `fillUnit`, `resultForm` continuam). Um `MutationObserver` no `<select>` (opções, texto, `disabled`, `required`, `aria-invalid`) mantém o campo em dia: opções dependentes (orçamento do produto) e os modais de cadastro rápido (a opção nova entra e fica escolhida) funcionam sem código extra.
- Aplicado a `x-form.select` e a todos os `<select>` de `resources/views` (31 selects em 20 arquivos; um teste Pest falha se surgir um `<select>` sem `x-picker`): `components/form/select` (usado em documents/form, post-sale/purchase-form, post-sale/result-form, products/form, quotes/create, settings/company, settings/users/form, tenders/documents, tenders/form), `components/settings/override-matrix`, `tenders/_item` (produto), `tenders/_quick-create` (segmento), `tenders/index` (3), `post-sale/_note-line`, `post-sale/purchase-form`, `post-sale/result-form` (2, inclusive o travado), `quotes/index` (5), `quotes/compare` (3), `quotes/create`, `calculator/index`, `calculator/saved` (4), `products/index`, `products/form` (fornecedor), `suppliers/index` (2), `suppliers/show`, `documents/index` (2), `admin/dashboard`, `settings/users/index`.

**Frete sempre total**
- Calculadora: composição (custo, frete, tributo, margem) e bloco "No preço de referência" agora em totais na quantidade ("(−) Custo total + frete total"); "Como o cálculo é feito" (etapa 2 e texto de apoio) usa referência × quantidade − (custo × quantidade + frete total) − tributo × quantidade = margem líquida total. `PriceResult::freightPerUnitCents()` e `freightPerUnit()` (JS) foram removidos; `PriceCalculator::totalOf()` ficou público e tem espelho `totalOf()` em `pricing.js`. Fórmulas e fixtures não mudaram (testes de fixture verdes sem alteração).
- Comparativo de orçamentos: saiu "R$ X/un com frete" (e `per_unit` do `QuoteComparison`); fica o custo total. O "/un" do preço unitário do melhor prazo não é frete e foi mantido.
- Rótulos "Frete total" em orçamento (colunas, campos, frete esperado, e-mail de pedido), compra, calculadora e cabeçalhos de CSV. Teste por busca em `lang/pt_BR` e `resources/views` impede voltar "frete … por unidade".

**Testes e verificação**
- Vitest: `tests/js/selectPicker.test.js` (filtro com acento, teclado atualizando o `<select>` e disparando `change`, opções dependentes, vazio, optgroup, limite) e `quickCreate.test.js` (movido do arquivo do A01). Pest: `SelectPickerTest`, `FreightTotalLabelsTest` e ajustes de textos nos testes existentes.
- `php artisan test` (1589), `vitest` (182), `pint --test` e `npm run build` verdes. Conferido no Chrome headless a 390 e 1440 px (formulário do edital com a lista aberta, filtros de orçamentos, resultado da calculadora): sem erros de console nem de CSP. `public/build` foi regenerado.
- Observação: a soma dos totais exibidos na composição pode diferir em centavos do total final (cada parte é arredondada separadamente); o total e a margem seguem as fórmulas das fixtures.

### Correções da revisão (REV11-01 a 07)
- **REV11-01:** o campo de busca do componente não deixa mais `input`/`change` subirem (`stopPropagation`); filtros com envio automático só reagem ao `<select>` de verdade. Conferido no Chrome headless em `quotes/create` (o filtro de envio automático que existe no sistema, além da calculadora): digitar e sair do campo = 0 envios; escolher = exatamente 1. Regressão em `selectPicker.test.js`.
- **REV11-02:** a composição da calculadora mostra a margem como resto (`total − custo − frete − tributo`), calculada dos mesmos centavos do total (`PriceCalculator::displayComposition()` e espelho `displayComposition()` em `pricing.js`); só exibição, valores guardados e fixtures inalterados. Testes (PHP e Vitest) somam as partes e comparam com o total para q = 3, 150, 400, 1000, 3000 e 7,5. A observação anterior sobre diferença de centavos deixou de valer.
- **REV11-03:** `form.reset()` ressincroniza o campo (ouvinte `reset` do formulário, removido no `destroy`). **REV11-04:** `mousedown` na lista é cancelado, então arrastar a barra de rolagem não fecha a lista. **REV11-05:** grupos viram `role=group` com `aria-labelledby`, "Nenhum resultado" e o aviso de "mais" ficam fora das opções e são anunciados por uma região `aria-live`, e `aria-selected` marca a opção escolhida (a ativa segue em `aria-activedescendant`). **REV11-06:** `fold` usa o intervalo `̀-ͯ` escapado.
- **REV11-07:** o teste de arquitetura agora percorre cada tag `<select>` balanceando aspas, `{{ }}` e `@diretiva(...)` (e confere a contagem por arquivo), e há um teste que renderiza páginas e confere `x-picker` em todos os selects do HTML final (DOM). Três textos de apoio passaram a dizer "frete total" (compra, custo total e nota do comparativo, margem bruta) e um teste cobre `quotes.php` e `post_sale.php`.
