# A02 (Seleção com busca e frete sempre total) — revisão única (QA + segurança + code review)

- **Revisor:** agente `revisor` (ADR-0015, revisão de 02/12) · **Data:** 2026-12-03
- **Escopo:** `git diff 9e69ca8..HEAD` (master), sem `public/build`. Spec: `docs/modulos/A02-selects-e-frete.md` (com "Implementação").
- **Execução:** Pest rodado uma vez: **1589 passaram (14836 asserções)**, 98 s. Vitest: 182 verdes. Nenhum arquivo de código alterado. **Não houve navegador real**: os achados REV11-01 e REV11-03 vêm de leitura do código e do comportamento padrão dos eventos do DOM (os testes Vitest usam objetos simulados e não os pegam); confirmar no Chrome antes de fechar.

## Veredito: **Aprovado com correções**

Nenhum achado alto. O aprimoramento progressivo está correto: o `<select>` nativo mantém `name`, `required`, `disabled`, `id` e é o único campo enviado (o `<input>` do seletor não tem `name`; não há campo oculto duplicado). O texto das opções entra sempre por `textContent` (nunca HTML), não há `eval`, `innerHTML` nem handler inline, nada novo é buscado (as opções são as `<option>` que o servidor já enviou) e o `MutationObserver` é desconectado no `cleanup` do Alpine, sem listeners globais soltos (só existem com a lista aberta e saem em `closeList`). IDs ARIA são únicos por instância (`picker-N`). O frete por unidade saiu de views, lang, JS, explicação, comparativo e CSV; fórmulas e fixtures não mudaram (diff vazio nelas; testes de fixture verdes). As correções abaixo são pontuais.

## Achados

### REV11-01 — Média — `resources/js/components.js:~330-345` (listeners do `input`), `resources/views/calculator/index.blade.php:60`, `resources/views/quotes/create.blade.php:36`
O `<input>` de busca é um campo de texto nativo e **dispara o próprio `change`** (ao perder o foco depois de digitar), antes do `blur`. Esse evento sobe até o `<form x-on:change="submit">` dos filtros com envio automático (e até `resultForm x-on:change="refresh"`, `commitmentItems`, etc.). Resultado provável: digitar na busca e sair do campo (Tab, clique fora) **envia o filtro sem ter escolhido nada**, e ao escolher com o mouse após digitar pode haver um segundo envio. O `setValue` já garante um único `change` do `<select>` (e o `input` do select é inofensivo), então o problema é só o `change`/`input` do campo de texto.
**Correção:** no campo criado em `mount()`, `input.addEventListener('change', (e) => e.stopPropagation())` (o `input` de digitação também deveria parar de subir: `stopPropagation` no `input` do campo de texto, já que `x-on:input` de ancestrais não tem o que fazer com o texto da busca). Teste Vitest: disparar `change` no campo de texto e verificar que um ouvinte no ancestral não é chamado; em Pest/Browser, filtro com digitação sem escolha não envia.

### REV11-02 — Média — `resources/js/components.js` (`priceCalculator`, `bars`/legendas), `resources/views/components/pricing/composition-bar.blade.php`, `app/Support/Pricing/PriceExplanation.php`; nota em "Implementação" ("podem diferir em centavos")
Medi com a calculadora: a soma das partes exibidas (custo total + frete total + tributo total + margem total) difere do total final em **1 centavo com quantidades pequenas, mas cresce com a quantidade**: custo 12,00, frete 1.003,00, tributo 15%, margem 10%: q=3.000 → +R$ 0,01; q=150 → −R$ 0,45; q=1.000 → +R$ 3,00 (preço final unitário é arredondado ao centavo para cima, e o resto vira diferença de ordem q/2 centavos). A nota da spec diz "centavos", o que não vale para pedidos grandes, que são o caso de licitação. Para o usuário (diretor conferindo a composição) é inaceitável uma coluna cuja soma não fecha com o total exibido logo ao lado.
**Recomendo corrigir** (não é só nota): mostrar o último componente como resto, `margem exibida = total final − custo total − frete total − tributo total` (mesmo cálculo em `PriceExplanation`/blade e no JS, mantendo a margem líquida pelas fórmulas da fixture em outro campo), ou então incluir uma linha "Arredondamento" quando a diferença não for zero. Teste de propriedade: para uma lista de entradas (inclusive q grande e fracionada), soma exibida == total exibido, em PHP e em JS.

### REV11-03 — Baixa — `resources/js/components.js:740` (`quickCreate.openDialog`, `form.reset()`)
`form.reset()` restaura o `<select>` de segmento sem disparar `change`, nem o `MutationObserver` observa o valor; o campo do seletor mostra o texto antigo até receber foco (o `show()` chama `sync()`). Ao reabrir o modal, o segmento anterior aparece "selecionado" enquanto o valor enviado é o padrão.
**Correção:** depois de `form.reset()`, disparar `change` nos selects do formulário (ou `select.dispatchEvent(new Event('change'))` num laço) ou escutar o evento `reset` do formulário no `mount()` (`select.form?.addEventListener('reset', () => setTimeout(() => this.sync()))`, com remoção no `destroy`). Vale também para qualquer `reset` de formulário futuro.

### REV11-04 — Baixa — `resources/js/components.js` (ouvinte `blur`, lista), `mousedown` do `<ul>`
O `mousedown` só é tratado nos `<li>`; arrastar a **barra de rolagem da lista** (100 itens, `max-h-60`) tira o foco do campo, `leave()` fecha a lista e ela some no meio da rolagem (no celular, a rolagem por toque não é afetada).
**Correção:** `list.addEventListener('mousedown', (e) => e.preventDefault())` no `mount()`.

### REV11-05 — Baixa — `resources/js/components.js` (`render`)
Acessibilidade: (a) cabeçalhos de `optgroup` e "Nenhum resultado" são `li role=presentation` dentro de `role=listbox` (o padrão pede `role=group` com `aria-labelledby` ou, no vazio, anúncio via região `aria-live`; hoje o leitor de tela não anuncia "Nenhum resultado" nem a contagem). (b) `aria-selected` marca a opção ativa, não a escolhida; o correto é `aria-selected` na escolhida e `aria-activedescendant` na ativa (já presente). (c) `aria-label` do `<select>` só é copiado no `sync`. O fluxo de teclado (setas, Home/End, Enter, Esc, Tab) e o foco (label→campo, `select.focus()`→campo, `invalid`→campo, foco permanece no campo depois de Esc/escolha) estão corretos; 390 px: lista `fixed` com largura do campo, vira para cima; só falta `visualViewport` para o teclado virtual (ok para esta versão).
**Correção:** `role=group`/`aria-live=polite` no vazio e na mensagem de "mais"; `aria-selected` pela opção igual ao valor do `<select>`.

### REV11-06 — Baixa — `resources/js/components.js:~296` (`fold`)
A regex dos diacríticos foi colada com os **caracteres combinantes literais** (`[̀-ͯ]`), invisíveis no editor e sensíveis a normalização de arquivo; antes eram escapes `̀-ͯ`.
**Correção:** voltar para `/[̀-ͯ]/g` (o teste de "sem acento" continuaria verde).

### REV11-07 — Baixa — `tests/Feature/Layout/SelectPickerTest.php:13-20`, `tests/Feature/I18n/FreightTotalLabelsTest.php:12-17`, `lang/pt_BR/post_sale.php:155,221`, `lang/pt_BR/quotes.php:167,205`
Testes: (a) o teste de arquitetura casa `<select\b[^>]*>`: um `>` dentro do atributo (`@if ($a > 1)`, `{{ $x->y }}`, `x-on:change="a > b"`) corta a tag e pode dar falso positivo ou falso negativo (se o `x-picker` vier depois do corte), e ele não cobre `<select>` criado por JS nem confere se `x-picker` está em página com Alpine; o piso `>= 30` é frágil (31 hoje). Robustez melhor: contar `<select` e `x-picker` por arquivo com um parser simples (balanceando `{{ }}`/aspas) ou renderizar as telas principais e verificar `<select … x-picker` no HTML final. (b) O teste de frete "por unidade" só olha a mesma linha. (c) Textos ainda dizem "frete" sem "total" (`step_hint` da compra, `quotes.total`, nota do comparativo); a spec pede "Frete total" nos rótulos; são textos de apoio, não campos, mas vale alinhar ("frete total").
**Correção:** reforçar os dois testes como acima; ajustar os três textos.

## Respostas diretas

1. **Progressive enhancement / envio único:** ok, salvo REV11-01 (o `change` do campo de texto). `name`, `required`, `disabled`, `aria-invalid`, `aria-describedby` preservados. `setValue` dispara `input` e `change` uma vez só e só se o valor mudou; filtros `x-on:change="submit"` enviam uma vez.
2. **Segurança/UX:** texto sempre por `textContent`/`data-*` lido como texto; mensagens vêm de `data-picker-*` no `<html>` (escapadas pelo Blade). CSP: o seletor usa só CSSOM (`style.left/top`), compatível com `style-src 'self'`; sem eval. Sem vazamento: só as opções já enviadas. Dentro dos modais do A01 e com selects dependentes funciona (observer reflete trocas de opções; opção nova do cadastro rápido entra e fica escolhida); exceção: REV11-03 (`reset`).
3. **A11y/mobile:** REV11-04 e REV11-05; resto adequado.
4. **Frete:** nenhum frete por unidade restante (o `/un` do preço unitário no comparativo é preço, não frete). Arredondamento: **corrigir** (REV11-02), não aceitar como nota.
5. **Testes:** `quickCreate.test.js` foi movido sem perda (mesmo caso), `productPicker.test.js` substituído por `selectPicker.test.js` (cobre filtro, teclado, dependentes, vazio, optgroup, limite); os textos de `pricing.test.js` foram refeitos para totais (valores consistentes com q=400), `netMarginText` saiu junto com o campo; sem enfraquecimento. Ver REV11-07 sobre a robustez do teste de arquitetura.

## Contagem

Alta 0 · Média 2 (REV11-01, 02) · Baixa 5 (REV11-03 a 07). **Aprovado com correções**: tratar REV11-01 e 02 antes da homologação.

## Correções e aceite (03/12/2026)

REV11-01 a REV11-07 corrigidas pelo dev numa rodada única, com testes. Decisão do diretor em REV11-02: a composição mostra a margem como **resto** (total − custo − frete − tributo), de modo que as partes exibidas sempre somam o total; só exibição, os valores gravados não mudam.

**Teste intermitente achado pelo diretor na suíte completa:** `M01RulesQaTest` ("% _ ! \\ e aspas") falhava de vez em quando porque a razão social do fornecedor, o nome do arquivo do documento e o nome do segmento vinham do faker e podiam conter o caractere buscado (apóstrofo, por exemplo). Esses campos passaram a ser fixos no teste. Suíte: 1598 Pest, 192 Vitest. **A02 aceito.**
