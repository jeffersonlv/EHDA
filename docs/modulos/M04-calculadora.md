# M04 — Calculadora de precificação

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. A calculadora está no código (`PriceSimulationService`, `PriceSimulationController`). Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015) · **Data:** 2026-11-29 · **Situação:** plano para revisão do diretor de TI (perguntas na seção 8)
- **Linha do roadmap (SPEC 8):** simulação com a fórmula visível, salvar, partir de orçamento.
- **Base:** M0 aceito; M1 implementado (recebendo correções); M2 no worktree `ehda-m2` (branch `m2-editais`, ainda não mesclado); **M3 planejado e aprovado, implementado antes do M4**. Este plano usa os nomes do código real — `Module::Calculator`, `Module::Financials`, `CompanyScopedPolicy`, `PermissionResolver`, `@canModule`, `Auditable`, `DeletionGuard`/`GuardsDeletion`, `CsvExporter`, `Search::like`, `CompanyClock`, `ForgetsInput`, `TenderItem` (`quantity`, `unit`, `formattedQuantity()`), `TenderService::syncItems`, `TenderRequest`, item de menu `price-simulations.index` (já em `config/ehda.php`) — e os nomes do **plano do M3**: `Quote` (`price`, `freight` = total do pedido, `tax_pct`, `reference_quantity`, `unit`, `status`, `tender_item_id`, `code()`), `QuoteStatus::Answered`, `App\Support\Money` (centavos inteiros), `QuoteVisibility`, `CsvExporter::fromIterable()`, limitador `exports`. Se algum nome mudar na implementação do M3, vale o implementado.
- **Pré-requisito:** M2 e M3 aceitos e mesclados (FKs para `quotes` e `tender_items`; `Money` do M3).
- **Este plano não contém código de produção.** Código em inglês; textos em pt_BR via `lang/pt_BR/calculator.php`.
- **Tamanho:** uma sessão de dev. Ordem e corte na seção 1.4.

---

## 1. Escopo e ADRs

### 1.1 Dentro do M4

1. **Ferramenta de simulação** (ADR-0007): entradas custo unitário, frete por unidade, % tributo sobre a venda, % margem desejada, preço de referência (opcional) e quantidade; saídas **valor final sugerido** `final = (custo + frete) ÷ (1 − tributo% − margem%)`, **margem líquida no preço de referência** (R$ e %) e **veredito** "Compensa" / "Não compensa" / "Sem veredito".
2. **Regra de arredondamento única** (centavos, meio-para-cima) implementada **duas vezes com os mesmos vetores de teste**: PHP no servidor (fonte da verdade) e JS no front (prévia ao vivo, Alpine CSP).
3. **"Como o cálculo é feito"** com as três etapas e o exemplo com os valores da tela (como `design/canvas/Calculadora.dc.html`).
4. **Salvar simulação** (`price_simulations`), abrir, corrigir, salvar como nova, excluir; **lista de simulações salvas** (bloco na calculadora + tela completa), exportação CSV.
5. **Partir de um orçamento** (pré-preenche custo, frete por unidade, tributo, quantidade, produto e item de edital) e **de um item de edital** (pré-preenche preço de referência, quantidade, produto).
6. Permissões: módulo **Calculadora** (5 ações) + **"Margens e valores financeiros"** (seção 3.6) + "Negar Ver" de Orçamentos/Editais/Produtos.
7. Auditoria, isolamento A × B, exclusão segura (simulação e bloqueios novos em orçamento, produto, item de edital e edital).
8. Ganchos nos módulos anteriores: botão "Simular" (M3 — lista, devolutiva, comparativo), "Simular" por item e resumo **"Simulações salvas"** no EditalDetalhe (M2, item deixado para o M4), coluna **`tender_items.reference_price`** (P5).

### 1.2 Fora do M4

| Item | Módulo |
|---|---|
| Uso do tributo da simulação na "margem calculada" do pós-venda; qual simulação vale para o item | M5 (o M4 só grava `tender_item_id` e deixa o dado disponível) |
| Tributo padrão da empresa (`companies.settings`), margem padrão | M6 (tela de configurações). Sem padrão no M4: campos vazios. |
| Simulação de vários itens de uma vez / por edital inteiro | Fora do MVP |
| Atualizar simulação salva quando o orçamento muda | Fora do MVP — a simulação é um retrato (D6) |

### 1.3 ADRs

| ADR | Status | Uso no M4 |
|---|---|---|
| 0007 Calculadora | Aceita | Fórmula, veredito só com referência, `tributo% + margem% ≥ 100%` = erro de validação, fórmula visível com o exemplo, avulsa ou a partir de orçamento, salvar. |
| 0012 Permissões | Aceita | `Module::Calculator` (view/create/update/delete/export) + `Module::Financials` (view/export) — seção 3.6. |
| 0003 Isolamento | Aceita | `BelongsToCompany` + `HasPublicUuid`; 404 entre empresas; UUIDs de orçamento/item de edital resolvidos no escopo; teste A × B em toda rota. |
| 0008 Orçamentos | Aceita | Origem "orçamento respondido"; `quotes.freight` é total do pedido ⇒ divide pela `reference_quantity`. |
| 0009 Responsivo | Aceita | Seção 4 (`Resp19Calculadora`). |
| 0010 Resultado por item | Aceita | Simulação ligada ao **item** do edital (`tender_item_id`), não ao edital. |
| 0013, 0014, 0002, 0015 | Aceitas | Suposições de UX; sem serviço externo (cálculo local, sem pacote); stack; processo. |

**Nenhum ADR em "Proposta" é usado. Nada bloqueado.**

### 1.4 Ordem de trabalho (e corte)

1. `PriceCalculator` (PHP) + acréscimos em `Money` + **vetores compartilhados** (`tests/Fixtures/price-calculator-cases.json`) + `resources/js/pricing.js` + testes Pest/Vitest. **Não corta.**
2. Migration, model, policy, rotas, `PriceSimulationRequest`, isolamento e permissões.
3. Tela da calculadora: render do servidor + Alpine ao vivo + "Como o cálculo é feito" + prévia sem JS.
4. Salvar / abrir / corrigir / excluir + auditoria.
5. Origens: orçamento e item de edital (+ "Simular" no M3).
6. Simulações salvas (lista, filtros) + CSV + visibilidade "Margens".
7. Bloqueios de exclusão em M2/M3 (tabela 2.6). **Não corta.**
8. **Se faltar tempo** (vai para o início do M5): seletor "Partir de um orçamento" dentro da calculadora (a entrada pelo botão "Simular" do M3 continua), "Salvar como nova", resumo "Simulações salvas" no EditalDetalhe, campo `reference_price` no formulário de itens (sem ele, o pré-preenchimento usa a última simulação salva do item — P5).

---

## 2. Cálculo, banco de dados e regras

### 2.1 Regra de cálculo e arredondamento (normativa — vale para PHP e JS)

Tudo em **inteiros**, sem `float` e sem bcmath/GMP (não disponíveis no Hostinger): dinheiro em **centavos**, percentuais em **centésimos de ponto percentual** (`bp`: 8,5% = 850; 100% = 10 000), quantidade em **milésimos**.

**Entradas não são arredondadas**: mais casas do que a coluna aceita é erro de validação (`decimal:0,2` / `decimal:0,3`), nunca truncamento silencioso. **Só as saídas são arredondadas**, uma vez cada, com:

> `roundDiv(n, d)` = divisão inteira com **meio-para-cima simétrico** (meio centavo/meio bp afasta-se do zero: 2,5 → 3; −312,5 → −313). Implementação: `sinal × intdiv(2·|n| + |d|, 2·|d|)`. Igual ao `round()` padrão do PHP (`PHP_ROUND_HALF_UP`); **no JS não usar `Math.round`** (arredonda −2,5 para −2): usar `BigInt` com a mesma fórmula.

| # | Saída | Cálculo (inteiros) | Exemplo da tela (11,20 · 0,80 · 8,5% · 15% · ref 17,90 · 400 un) |
|---|---|---|---|
| 1 | Valor final unitário (`final_price`) | **`ceilDiv`**`((custo + frete) × 10 000, 10 000 − tributo − margem)` — **teto ao centavo** (resposta P3 do diretor) | 1 200 × 10 000 ÷ 7 650 = 1 568,63 → **R$ 15,69** |
| 2 | Tributo no preço de referência | `roundDiv(ref × tributo, 10 000)` | 1 790 × 850 ÷ 10 000 = 152,15 → R$ 1,52 |
| 3 | Margem líquida unitária (`net_margin`, pode ser negativa) | `ref − custo − frete − (2)` | 1 790 − 1 200 − 152 = **R$ 4,38** |
| 4 | Margem líquida % | `roundDiv((3) × 10 000, ref)` — calculada **sobre o valor já arredondado em (3)**, para o usuário conferir com os números da tela | 438 × 10 000 ÷ 1 790 = 2 446,9 → **24,47%** |
| 5 | Veredito | sem referência ⇒ `null` ("Sem veredito"); senão `(4) ≥ margem` (comparação de inteiros, **igual compensa**) | 2 447 ≥ 1 500 → **Compensa** |
| 6 | Totais (valor final, margem líquida) | `roundDiv(unitário × quantidade_milésimos, 1 000)`; estouro ⇒ `null` ("—") | 1 569 × 400 = **R$ 6.276,00**; 438 × 400 = R$ 1.752,00 |
| 7 | Composição do valor final (barra) | tributo no final = `roundDiv(final × tributo, 10 000)`; margem = `final − custo − frete − tributo` (resíduo, para as partes somarem exatamente o final) | 1 569 = 1 120 + 80 + 133 + 236 |

Formatação: dinheiro "R$ 1.234,56"; percentuais calculados sempre com **2 casas** ("24,47%"); percentuais digitados exibidos como digitados ("8,5%"). Entrada aceita "11,20", "1.234,56" e "11.2" (com vírgula, pontos são milhar; sem vírgula, o ponto é decimal — mesma regra do `Money::parse` do M3 e do protótipo).

**Limites (garantem que nenhum intermediário passa de 2⁶² no PHP nem de 2⁵³ se o JS usasse `Number`):** custo e frete ≤ 99.999.999,99; referência ≤ 99.999.999,99; tributo e margem 0–99,99 cada; quantidade ≤ 9.999.999.999,999. Maior intermediário: `(custo + frete) × 10 000 × 2 ≈ 4 × 10¹⁴`. **Valor final acima de 999.999.999.999,99** (limite de `decimal(14,2)`, possível com tributo + margem perto de 100%) ⇒ erro de validação "O valor final passa do limite. Revise tributo e margem." Totais (6) podem estourar com quantidades enormes: aí "—", sem exceção (`Money::multiply` do M3 já devolve `null`).

**Consequência documentada (P3, decisão do diretor):** o valor final é arredondado **para cima** (teto ao centavo) para garantir a margem desejada. Caso fixado em teste: custo R$ 1,00, frete 0, tributo 17%, margem 15% ⇒ final **R$ 1,48**; com referência R$ 1,48 ⇒ margem líquida R$ 0,23 = 15,54% ⇒ **Compensa**. `ceilDiv(n, d)` para n ≥ 0, d > 0 = `intdiv(n + d − 1, d)`. As demais saídas continuam com `roundDiv` (meio-para-cima).

### 2.2 Serviços e classes de apoio

- `App\Support\Money` (M3) ganha: `roundDiv(int $n, int $d): int` (acima; `d = 0` ⇒ `DivisionByZeroError`; intermediário que vire `float` ⇒ `OverflowException`), `percentToBasisPoints(string): int` ("8,5" → 850), `formatPercent(int $bp): string` ("24,47%"), `quantityToMilli(string): int`.
- `App\Support\Pricing\PriceInput` (readonly: `costCents`, `freightCents`, `taxBp`, `marginBp`, `referenceCents?`, `quantityMilli`) com `fromValidated(array)`.
- `App\Support\Pricing\PriceCalculator::calculate(PriceInput): PriceResult` — **função pura**, sem banco, sem `auth`. Lança `InvalidPriceInput` (soma ≥ 10 000, custo ≤ 0, referência ≤ 0) e `PriceOutOfRange` (final acima do limite). `PriceResult` (readonly): `finalCents`, `taxAtReferenceCents?`, `netMarginCents?`, `netMarginBp?`, `verdict` (`PriceVerdict`), `finalTotalCents?`, `netMarginTotalCents?`, composição (`taxAtFinalCents`, `marginAtFinalCents`), e `explanation(): array` com as strings já formatadas das 3 etapas (a view só exibe).
- `App\Enums\PriceVerdict`: `worth_it` ("Compensa", tom `success`), `not_worth_it` ("Não compensa", `danger`), `no_reference` ("Sem veredito", `neutral`). `fromNullableBool()`/`toNullableBool()` (a coluna é `worth_it` booleano nulo, como na SPEC).
- `App\Services\Pricing\PriceSimulationService`:
  - `prefill(User, ?string $quoteUuid, ?string $tenderItemUuid): PriceDraft` — resolve **no escopo da empresa** e respeitando a visibilidade (3.6): orçamento só com `quotes.view` e `status = answered` (aguardando ⇒ ignorado + aviso "O orçamento ainda não foi respondido."); item só com `tenders.view`. Origem de outra empresa ou inexistente ⇒ ignorada sem mensagem (não revela existência). Regras de pré-preenchimento na 2.4.
  - `save(PriceSimulation $simulation, array $validated, User): PriceSimulation` — transação; resolve origens; **recalcula com `PriceCalculator`** e grava `final_price`, `net_margin`, `worth_it`, `calculation_version`; valores de resultado enviados pelo cliente nunca são lidos.
  - `delete(PriceSimulation)` — `DeletionGuard` (sem bloqueios no M4; o M5 pode acrescentar).
- `App\Support\Pricing\SimulationVisibility::for(User)` — um único ponto (lê `PermissionResolver` uma vez): `margins` (`financials.view`), `marginsExport` (`financials.export`), `quotes`, `tenders`, `products`. Views, CSV e o `prefill` só consultam esse objeto.
- **Front:** `resources/js/pricing.js` — funções puras com `BigInt` (`parseMoney`, `parsePercent`, `parseQuantity`, `roundDiv`, `calculate`, `formatMoney`, `formatPercent`), espelho de `PriceCalculator`; `resources/js/components.js` ganha o componente Alpine CSP `priceCalculator` (seção 4).

### 2.3 `price_simulations` — `2026_12_01_000001_create_price_simulations_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid` | | `HasPublicUuid` |
| `company_id` | foreignId → `companies` `cascadeOnDelete` | `BelongsToCompany` |
| `title` | string(120) nullable | rótulo livre. Sem título, a tela mostra um rótulo **montado na hora** pela origem, respeitando a visibilidade ("PE 045/2026 · item 1 · Detergente neutro 5 L", "ORC-0234 · Limpamais", "Simulação avulsa") — nada de origem é gravado no texto (não vaza edital para quem não vê Editais) |
| `product_id` | foreignId nullable → `products` **`restrictOnDelete`** | derivado da origem (orçamento ou item); avulsa = nulo |
| `quote_id` | foreignId nullable → `quotes` **`restrictOnDelete`** | só orçamento respondido |
| `tender_item_id` | foreignId nullable → `tender_items` **`restrictOnDelete`** | usado no M5 |
| `cost` | decimal(14,2) | > 0, unitário |
| `freight` | decimal(14,2) | ≥ 0, **por unidade** (P2) |
| `tax_pct` | decimal(5,2) | 0–99,99 |
| `margin_pct` | decimal(5,2) | 0–99,99; `tax_pct + margin_pct < 100` |
| `reference_price` | decimal(14,2) nullable | > 0 |
| `quantity` | decimal(14,3) | > 0, padrão 1 |
| `final_price` | decimal(14,2) | **gravado pelo servidor** |
| `net_margin` | decimal(14,2) nullable | **R$ por unidade**, com sinal; nulo sem referência. O % não é gravado (pode passar de ±999,99%; é recalculado por `PriceCalculator` a partir das colunas — P8) |
| `worth_it` | boolean nullable | nulo = sem veredito |
| `calculation_version` | unsignedTinyInteger default 1 | versão da regra 2.1; mudança futura de arredondamento sobe a versão sem reescrever o histórico |
| `created_by`, `updated_by` | foreignId nullable → `users` `nullOnDelete` | |
| timestamps | | |

Índices: `index(company_id, created_at)` (lista), `index(company_id, worth_it)`, `index(quote_id)`, `index(tender_item_id)`, `index(product_id)`.

Fora do `$fillable`: `company_id`, `product_id`, `quote_id`, `tender_item_id`, `final_price`, `net_margin`, `worth_it`, `calculation_version`, `created_by`, `updated_by`. Casts: decimais como string (`decimal:2`/`decimal:3`), nunca `float`.

**`tender_items.reference_price`** — `2026_12_01_000002_add_reference_price_to_tender_items_table.php`: decimal(14,2) nullable, "Valor de referência unitário" (estimado do edital). Não é campo travado pelo resultado (P5).

### 2.4 Model e regras de origem

`App\Models\PriceSimulation` — `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion`: relações `product()`, `quote()`, `tenderItem()`, `creator()`, `updater()`; `verdict(): PriceVerdict`; `result(): PriceResult` (recalcula das colunas — usado para %, totais, composição e explicação); `label(SimulationVisibility): string`; `origin(): string` (`quote`/`tender_item`/`standalone`); escopos `filter(array, SimulationVisibility)` e `listOrder()` (`created_at desc`). Para o evento `deleted` do `Auditable`, `name` = `title` ou `uuid`.

Acréscimos: `Quote::priceSimulations()` + `deletionBlockers()` "Usado em N simulações."; `Product::priceSimulations()` + "Usado em N simulações."; `TenderItem::priceSimulations()`; `Tender::deletionBlockers()` "N itens têm simulações salvas."

**Pré-preenchimento (`prefill`) — precedência:**

| Campo | A partir de orçamento (`?quote=`) | A partir de item (`?tender_item=`) | Avulsa |
|---|---|---|---|
| Custo | `quote.price` | vazio (ou o do orçamento, se veio junto) | vazio |
| Frete/un | `roundDiv(quote.freight × 1 000, reference_quantity_milli)` com dica "R$ 320,00 ÷ 400 un"; frete 0 ⇒ 0 "Incluso"; frete **nulo** ⇒ vazio + aviso "O orçamento não informou frete." | vazio | vazio |
| Tributo | `quote.tax_pct` com dica "destacado pelo fornecedor — confira o tributo da sua venda" (P6); nulo ⇒ vazio | vazio | vazio |
| Margem | vazio | vazio | vazio |
| Referência | `tender_item.reference_price` se o orçamento tem item e o usuário vê Editais | `tender_item.reference_price` (P5) | vazio |
| Quantidade | item do orçamento (se visível) ⇒ `tender_item.quantity`; senão `quote.reference_quantity` | `tender_item.quantity` | 1 |
| Item / produto | `quote.tender_item_id` (se visível) / `quote.product_id` | o item / `item.product_id` | nulos |

Na gravação: orçamento e item juntos precisam ser do **mesmo produto** (senão "O orçamento é de outro produto."); orçamento precisa estar respondido. **A origem é fixada na criação** (D5): `update` ignora `quote`/`tender_item`.

### 2.5 Simulação salva é um retrato

Os valores ficam como foram salvos; corrigir a devolutiva do orçamento depois **não** altera a simulação (D6). Abrir uma simulação mostra os valores gravados; `final_price`/`net_margin`/`worth_it` gravados são exibidos e o teste garante que coincidem com `result()` na versão 1.

### 2.6 Exclusão segura — acréscimos às tabelas do M1 (2.9), M2 (2.8) e M3 (2.7)

| Registro | Bloqueado quando | Efeito quando permitido |
|---|---|---|
| **Simulação** (novo) | nunca no M4 (M5 decide se o uso no pós-venda bloqueia) | apaga a linha, audita |
| Orçamento | usado em simulação — "Usado em N simulações." (previsto no M3) + FK `restrict` | — |
| Produto | + simulação — "Usado em N simulações." + FK `restrict` | — |
| Item de edital | com simulação: não sai nem troca de produto em `TenderService::syncItems` (quantidade, unidade e `reference_price` podem mudar) + FK `restrict` | — |
| Edital | algum item com simulação | — |

### 2.7 Factories e seed

- `PriceSimulationFactory` (estados `standalone()`, `fromQuote(Quote)`, `forTenderItem(TenderItem)`, `withReference(string)`), sempre gravando os resultados via `PriceCalculator` (nunca à mão).
- Seed idempotente pela `PriceSimulationService` (sem auditoria): empresa A — as 4 do protótipo: PE 045 · item 1 · Detergente a partir do ORC-0234 Limpamais (11,20 · 0,80 · 8,5% · 15% · ref 17,90 · 400 ⇒ 15,69 · 24,47% · Compensa); PE 045 · item 2 · Desinfetante a partir de orçamento da Brilho Sul com veredito **Não compensa**; "Monitor 24\"" avulsa sem referência; PE 112 · Luva nitrílica **Compensa**. `reference_price` preenchido nos itens 1 e 2 do PE 045 (17,90 e 17,20). Empresa B: 1 simulação própria.

---

## 3. Rotas, controllers, Form Requests e policy

### 3.1 Rotas — `routes/calculator.php` (acrescentar ao `foreach` de `bootstrap/app.php`)

Grupo `Route::middleware(['auth', 'company'])->prefix('calculator')->name('price-simulations.')`. `{simulation}` por UUID (escopo global ⇒ outra empresa = **404**). Sem rota aninhada. Toda rota com `->can(...)` e `$this->authorize(...)`.

| Método | URI | Nome | Autorização |
|---|---|---|---|
| GET | `/calculator` | `price-simulations.index` | `viewAny` — a ferramenta + 5 últimas salvas (`?quote=&tender_item=`); é o item de menu já configurado |
| POST | `/calculator/preview` | `price-simulations.preview` | `viewAny` — "Calcular" sem JS: valida, calcula no servidor e devolve a mesma tela (não grava, não audita) |
| GET | `/calculator/simulations` | `price-simulations.saved` | `viewAny` — lista completa (`?q=&verdict=&origin=&tender=&period=`) |
| GET | `/calculator/simulations/export` | `price-simulations.export` | `export` · `throttle:exports` |
| POST | `/calculator/simulations` | `price-simulations.store` | `create` |
| GET | `/calculator/simulations/{simulation}` | `price-simulations.show` | `view` — a ferramenta carregada com a simulação |
| PUT | `/calculator/simulations/{simulation}` | `price-simulations.update` | `update` |
| DELETE | `/calculator/simulations/{simulation}` | `price-simulations.destroy` | `delete` |

`/export` antes de `/{simulation}`. **Ajuste no M3:** onde o plano do M3 diz `Route::has('calculator.create')` / `calculator.create?quote=`, usar `Route::has('price-simulations.index')` e `price-simulations.index?quote={uuid}`, exigindo `calculator.view` (simular não grava; salvar exige `create` na própria calculadora).

### 3.2 Controllers

`PriceSimulationController` (`index`, `preview`, `saved`, `export`, `store`, `show`, `update`, `destroy`). Finos: autorizam, validam, chamam `PriceSimulationService`/`PriceCalculator`, devolvem view ou redirect com flash. Sem `DB`/`Storage` (teste de arquitetura).

- `index`: `prefill` (2.4) → view com valores iniciais **e resultado calculado no servidor** (a página nasce correta sem JS); bloco "Simulações salvas" (5, mesmo `filter`/visibilidade da lista); seletor "Partir de um orçamento" (só com `quotes.view`): orçamentos **respondidos** da empresa, últimos 90 dias, `limit 100`, rótulo "ORC-0234 · Limpamais · Detergente neutro 5 L · R$ 11,20"; mudar o seletor = GET `?quote=` (Alpine `autoSubmit` do M3; sem JS, botão "Carregar").
- `preview`: mesmo `PriceSimulationRequest`; erro ⇒ volta com `old()`; ok ⇒ `view('calculator.index')` com o resultado do servidor.
- `store` ⇒ redireciona para `show` com flash "Simulação salva." ; `update` idem "Simulação atualizada."; "Salvar como nova" na tela de uma simulação salva = `store` com os mesmos campos (sem origem nova: herda `quote`/`tender_item` da simulação aberta, revalidados).
- `saved`: filtros `q` (título, produto¹, "ORC-0234"/"234"² via `Search::like`), `verdict` (`worth_it`/`not_worth_it`/`no_reference`), `origin` (`quote`/`tender_item`/`standalone`), `tender` (UUID do edital, só com `tenders.view`), período por `created_at` no fuso da empresa (`30`, `90`, `all` padrão, `custom`); UUID de outra empresa ⇒ vazio. Paginação 20, `withQueryString()`. Eager load `product`, `quote.supplier`, `tenderItem.tender`, `creator`.

### 3.3 Form Request — `PriceSimulationRequest` (preview, store, update)

`prepareForValidation`: normaliza números pt-BR (`Money::parse`); `ForgetsInput` remove `quote` sem `quotes.view`, `tender_item` sem `tenders.view`, e ambos no `update`; remove `final_price`, `net_margin`, `worth_it`, `company_id`, `product_id` (ignorados de qualquer forma).

| Campo | Regras |
|---|---|
| `cost` | required, numeric, `gt:0`, `max:99999999.99`, `decimal:0,2` |
| `freight` | required, numeric, `min:0`, `max:99999999.99`, `decimal:0,2` ("Use 0 se o frete está incluso.") |
| `tax_pct` | required, numeric, `min:0`, `max:99.99`, `decimal:0,2` |
| `margin_pct` | required, numeric, `min:0`, `max:99.99`, `decimal:0,2` |
| `reference_price` | nullable, numeric, `gt:0`, `max:99999999.99`, `decimal:0,2` |
| `quantity` | required, numeric, `gt:0`, `max:9999999999.999`, `decimal:0,3` |
| `title` | nullable, string, max 120 |
| `quote` | nullable, uuid, `exists` em `quotes` da empresa **com `status = answered`** ("Escolha um orçamento respondido.") |
| `tender_item` | nullable, uuid, `exists` em `tender_items` da empresa |
| **after** | `percentToBasisPoints(tax) + percentToBasisPoints(margin) ≥ 10 000` ⇒ erro em `margin_pct`: "Tributo + margem precisam somar menos de 100%." (comparação em inteiros, nunca `float`: 49,99 + 50,01 = 100 exato); `PriceOutOfRange` ⇒ erro em `margin_pct` "O valor final passa do limite…"; orçamento e item de produtos diferentes ⇒ erro em `quote` |

### 3.4 Policy

`PriceSimulationPolicy extends CompanyScopedPolicy`, `module()` = `Module::Calculator`. Sem sobrescritas: usar a calculadora (inclusive avulsa) não depende de outros módulos; origens e colunas de outros módulos são filtradas pela visibilidade (3.6), não pela policy. Ordem fixa da base: outra empresa ⇒ 404 antes de 403; admin da plataforma ⇒ 404.

### 3.5 Auditoria

`price_simulations.{created,updated,deleted}` pelo `Auditable` (snapshot com entradas e resultados — valores de negócio, sem dado pessoal; nada a redigir); `price_simulations.exported` com `meta.filters`, `meta.rows` e `meta.with_margins` (bool); `quotes.delete_blocked`/`products.delete_blocked`/`tenders.delete_blocked` com o motivo novo. `preview` e abrir a calculadora **não** auditam (não gravam).

### 3.6 Visibilidade — "Margens e valores financeiros" e "Negar Ver" de outros módulos

**Proposta para "Margens" (P1).** O ADR-0012 manda ocultar "margens e valores de compra" sem o "Ver" em Margens, e o Operador padrão tem Calculadora (ver/criar/editar) **sem** Margens. Fechar a calculadora inteira tornaria o preset do Operador inútil; não ocultar nada ignora o ADR. Proposta: **oculta-se o resultado de margem; a ferramenta de preço continua.**

| Sem "Ver" em Margens | Fica visível | Fica oculto (HTML não renderiza; CSV sem a coluna) |
|---|---|---|
| Calculadora, simulação salva | todas as entradas (inclusive **margem desejada**, que é parâmetro da fórmula), valor final unitário e total, tributo no preço de referência, **veredito** (rótulo "Compensa/Não compensa" — é o que o Operador precisa para decidir o lance) | **margem líquida** (R$ e %, unitária e total); valor em R$ da fatia "Margem" na composição (fica só o % desejado); exemplo numérico da etapa 2 de "Como o cálculo é feito" (fica a fórmula + "Disponível para quem vê Margens e valores financeiros"); na etapa 3, os percentuais ("24,47% ≥ 15,00%") — fica só o veredito |
| Lista de simulações salvas / bloco na calculadora | Simulação, Origem, Valor final, Ref., Veredito, Salva em | coluna "Margem líq." |
| CSV | — | colunas de margem líquida exigem **`financials.export`** (o módulo Margens tem ação Exportar própria justamente para isso); só `financials.view` vê na tela mas exporta sem elas |

Justificativa e limite, dito com franqueza: quem vê custo, frete, tributo e referência consegue **derivar** a margem com uma conta à mão. Portanto, nesta tela, ocultar é **mínimo de exposição** (o número pronto não aparece nem circula em CSV), não sigilo forte. Os valores realmente sensíveis do ADR — compra efetiva, NF, margem tributada — são do M5, onde a regra vale sem esse atalho. Se o diretor preferir regra estrita, a alternativa é exigir `financials.view` para abrir a calculadora (e o preset do Operador perde a Calculadora); a troca fica num ponto só (`SimulationVisibility` + `PriceSimulationPolicy`).

**Outros módulos** (padrão SEC1-01 do M1 e 3.6 do M3: dado de outro módulo depende do "Ver" daquele módulo, na tela e no CSV):

| Sem "Ver" em | Tela | CSV | Entrada |
|---|---|---|---|
| **Orçamentos** | seletor "Partir de um orçamento" some; origem mostra "Orçamento" sem código e sem fornecedor; dica de frete "÷ 400 un" some | colunas "Orçamento", "Fornecedor" fora | `?quote=` e `quote` ignorados |
| **Editais** | origem sem edital/item; filtro Edital some; rótulo automático não usa edital | colunas "Edital", "Item" fora | `?tender_item=`, `tender_item`, `?tender=` ignorados |
| **Produtos** | nome do produto continua (identidade, como P1 do M3), sem link | — | — |
| **Calculadora** (nas telas de outros módulos) | "Simular" (M3, EditalDetalhe) e resumo "Simulações salvas" somem; o resumo mostra só a contagem, nunca margem | — | — |

### 3.7 Exportação CSV

`CsvExporter` (BOM, `;`, neutralização de fórmula), mesmo `filter()` da lista, vírgula decimal sem milhar (D10 do M3). Colunas: Simulação; Origem; Orçamento¹; Fornecedor¹; Edital²; Item²; Produto; Quantidade; Custo unitário; Frete por unidade; Tributo (%); Margem desejada (%); Valor final unitário; Valor final total; Preço de referência; Margem líquida unitária³; Margem líquida (%)³; Margem líquida total³; Veredito; Salva em; Salva por. ¹ `quotes.view`; ² `tenders.view`; ³ `financials.export`.

---

## 4. Telas (`design/canvas/Calculadora.dc.html`, `Resp19Calculadora.dc.html`) e responsividade

Comum: `<x-layouts.app>` + `<x-page-header>` ("Calculadora de precificação" · "Simulação: veja se a negociação compensa antes de dar o lance."); componentes do M1 (`form/*`, `empty-state`, `list-footer`, `row-actions`, `form-actions` fixo no rodapé < 1024, `pagination`); novos `components/pricing/verdict-badge`, `components/pricing/composition-bar` (larguras por **classes utilitárias em degraus de 5%** ou atributo `style` gerado no servidor — conferir a CSP `style-src`; nenhum hexadecimal na view).

| Tela | Conteúdo | 390 px | 768 px | 1440 px |
|---|---|---|---|---|
| Calculadora (`index`/`show`) | **Entradas:** Partir de um orçamento¹ (opcional), Custo unitário*, Frete por unidade* (dica de origem), Tributo sobre a venda* %, Margem desejada* % (aviso "Tributo + margem precisam somar menos de 100%."), Preço de referência / lance pretendido (opcional, "usado para o veredito"), Quantidade*, Título (opcional). **Resultado:** Valor final sugerido (unitário) + total para N un; composição (Custo, Frete, Tributo, Margem³); bloco "No preço de referência" — referência, (−) custo + frete, (−) tributo, Margem líquida³; selo do veredito + texto ("A margem no preço de referência supera a desejada (15,00%)." / "Abaixo da margem desejada… Renegocie custo/frete ou reveja o lance." / "Informe o preço de referência para ver se a negociação compensa."). Botões **Salvar simulação** (`create`) / **Salvar alterações** (`update`, em `show`) / **Salvar como nova** (`create`, em `show`) / **Calcular** (só sem JS, `<noscript>`/botão secundário) / **Limpar** (link para `/calculator`) / **Excluir** (`delete`, em `show`). **Como o cálculo é feito** (etapas 1–3 com exemplo; etapa 2 e números da 3 só com Margens³). **Simulações salvas** (5) + "Ver todas". | entradas em 1 coluna; resultado, veredito e "Como o cálculo é feito" logo abaixo; **Salvar fixo no rodapé**; simulações em cards | entradas em 2 colunas; resultado abaixo | entradas à esquerda, resultado à direita (protótipo); fórmula e lista abaixo |
| Simulações salvas (`saved`) | busca, filtros Veredito, Origem, Edital², período; colunas Simulação, Origem, Valor final, Ref., Margem líq.³, Veredito, Salva em (+ por); ações Abrir, Excluir; Exportar (`export`) | cards sem perder campo; veredito em pílula | cards em 2 colunas | tabela |
| EditalDetalhe (M2) | por item: "Simular" (`price-simulations.index?tender_item=`); resumo **"Simulações salvas · N"** → `saved?tender=` (só `calculator.view` e contagem por `withCount`, sem N+1) | no card do item | | |
| Orçamentos (M3) | "Simular" na lista (respondidos), devolutiva e comparativo → `?quote=` | | | |

¹ só `quotes.view`; ² só `tenders.view`; ³ só `financials.view`.

**Comportamento do front (Alpine CSP, `priceCalculator`):** valores iniciais e textos vêm de `data-*` renderizados pelo servidor (o HTML já traz o resultado do servidor — funciona sem JS); a cada `input`, recalcula com `pricing.js` e atualiza só `x-text`/classes; sem `eval`, sem expressões no HTML além de propriedades/métodos. Mostra os mesmos erros que o servidor (decimais demais, soma ≥ 100%, final fora do limite) e desabilita "Salvar" enquanto houver erro — **só conveniência**: o POST é sempre revalidado e recalculado; a tela após salvar mostra os números do servidor. O componente recebe `data-show-margins="0|1"`; sem Margens os elementos de margem **nem existem no HTML**. Alvos ≥ 44 px; `inputmode="decimal"`; sem rolagem horizontal; nenhuma requisição externa.

---

## 5. Testes obrigatórios

Padrão M0–M3: dados de outras empresas criados **antes** do `actingAs`; helpers `memberFor`, `companyAdminFor`, `platformAdmin`, `roleOf`; `PermissionManager` para perfis sob medida; `travelTo`.

### 5.1 Unitários da fórmula — `tests/Unit/Pricing/PriceCalculatorTest.php`, `tests/Unit/Support/MoneyRoundingTest.php`, `tests/js/pricing.test.js`

**Vetores compartilhados** em `tests/Fixtures/price-calculator-cases.json` (entrada em texto pt-BR → saídas em centavos/bp/veredito/erro), lidos **pelo Pest (dataset) e pelo Vitest** — mesmo arquivo, mesmas respostas; divergência PHP × JS quebra o CI. Casos mínimos (valores conferidos):

| Caso | Entrada (custo · frete · trib · marg · ref · qtd) | Esperado |
|---|---|---|
| Protótipo | 11,20 · 0,80 · 8,5 · 15 · 17,90 · 400 | final 15,69; tributo ref 1,52; margem 4,38 = 24,47%; Compensa; totais 6.276,00 / 1.752,00 |
| Frete zero ("frete nulo") | 11,20 · 0 · 8,5 · 15 · 17,90 | final 14,64; margem 5,18 = 28,94% |
| Zeros | 10,00 · 0,50 · 0 · 0 | final 10,50 exato (= custo + frete) |
| Empate meio centavo | 0,02 · 0 · 10 · 10 | 2,5 centavos → **0,03** |
| Precisão de ponto flutuante | 0,10 · 0,20 · 0 · 0 | **0,30** (em `float` daria 0,30000000000000004) |
| Dízima | 100,00 · 0 · 0 · 33,33 | 14 999,25 → **149,99** |
| Soma limite válida | 1,00 · 0 · 49,99 · 50 | final 10.000,00 |
| Soma = 100% | 1,00 · 0 · 50 · 50 / 49,99 · 50,01 | **erro de validação** (inteiros, sem `float`) |
| Soma > 100% | 1,00 · 0 · 60 · 50 | erro |
| Valores grandes válidos | 99.999.999,99 · 99.999.999,99 · 0 · 0 | 199.999.999,98 exato |
| Valores grandes válidos 2 | 99.999.999,99 · 0 · 0 · 99 | 9.999.999.999,00 |
| Fora do limite | 99.999.999,99 · 99.999.999,99 · 0 · 99,99 | final 1.999.999.999.800,00 > limite ⇒ **erro**, sem exceção não tratada |
| Igual compensa | 75,00 · 0 · 10 · 15 · 100,00 | margem 15,00 = 15,00% ⇒ **Compensa** |
| Um centavo abaixo | 75,01 · 0 · 10 · 15 · 100,00 | 14,99% ⇒ Não compensa |
| Margem negativa | 20,00 · 0 · 10 · 15 · 10,00 | tributo 1,00; margem −11,00 = −110,00%; Não compensa |
| Meio bp negativo | 0,30 · 0 · 10 · 15 · 0,32 | margem −0,01; −312,5 bp → **−3,13%** (simétrico; `Math.round` daria −3,12) |
| Meio bp positivo | 0,01 · 0 · 10 · 15 · 1,60 | 8 937,5 → **89,38%** |
| Tributo meio centavo | 1,00 · 0 · 5 · 10 · 100,10 | tributo 5,005 → **5,01** |
| Referência = final, preço baixo | 1,00 · 0 · 17 · 15 · 1,47 | final 1,47; margem 0,22 = 14,97% ⇒ **Não compensa** (2.1, P3) |
| Sem referência | qualquer | margem `null`, veredito "Sem veredito" |
| Quantidade fracionária / mínima | 15,69 × 12,5 / × 0,001 | 196,13 (196,125 → meio-para-cima) / 0,02 (0,01569 → 0,02) |
| Estouro de total | final 999.999.999.999,99 × 9.999.999.999,999 | total `null` ("—"), sem exceção |
| Entrada com casas demais | 11,205 / 8,555 / quantidade 1,0005 | erro (não arredonda entrada) |
| Parse | "1.234,56", "11,2", "11.2", " 11,20 " | 123 456 / 1 120 / 1 120 / 1 120 centavos |
| Composição | protótipo | 1 120 + 80 + 133 + 236 = 1 569 (soma exata) |

Mais: `roundDiv` com `d = 0` ⇒ erro; nenhum `float` em `PriceCalculator`/`Money` (teste de arquitetura: proibir `(float)`, `floatval`, `round(`, `number_format` sobre não-inteiros nessas classes); `PriceVerdict` ↔ booleano nulo.

### 5.2 Isolamento A × B — `tests/Feature/Tenancy/PriceSimulationsIsolationTest.php`

1. **Inventário de rotas:** dataset com todas as rotas `price-simulations.*`; falha se surgir rota nova fora dele.
2. Admin da A com UUID de simulação da B em `show`/`update`/`destroy` (HTML e JSON) ⇒ **404**; simulação da B intacta.
3. `index?quote=` e `?tender_item=` com UUID da B ⇒ calculadora em branco, **sem** valor, nome ou aviso da B.
4. `store`/`preview` com `quote`/`tender_item` da B ⇒ erro de validação, nada gravado.
5. **A × A':** orçamento **aguardando** da A ⇒ erro; orçamento e item de **produtos diferentes** ⇒ erro; `update` tentando trocar a origem ⇒ ignorado.
6. Lista, bloco "Simulações salvas", filtros (`?tender=` da B ⇒ vazio, sem 500), CSV e resumo do EditalDetalhe da A sem nada da B.
7. `company_id`, `product_id`, `final_price`, `net_margin`, `worth_it`, `calculation_version`, `created_by` no corpo são ignorados: `final_price=0,01` enviado ⇒ gravado o calculado pelo servidor.
8. Admin da plataforma ⇒ **404** em todo o inventário.

### 5.3 Permissões — `tests/Feature/Permissions/CalculatorPermissionTest.php`

- Sem `calculator.view` ⇒ 403 em todas as rotas; item "Calculadora" fora do menu; "Simular" some no M3 e no EditalDetalhe; resumo "Simulações salvas" some.
- Só `view` ⇒ usa a calculadora e o `preview`, vê salvas; 403 em store/update/destroy/export; sem botões no HTML.
- Cada ação libera só a sua rota; `deny` individual sobre perfil que permite ⇒ 403; `allow` sobre perfil que nega ⇒ passa.
- **Operador padrão** (calculadora ver/criar/editar, sem Margens): simula, salva, corrige; 403 em excluir/exportar; **nenhum** "Margem líquida", valor da fatia "Margem", exemplo da etapa 2 nem "24,47%" no HTML de index/show/saved/preview; veredito presente.
- **Gestor** (Margens ver + exportar): vê tudo; CSV com colunas de margem.
- `financials.view` **sem** `financials.export` + `calculator.export` ⇒ CSV sem colunas de margem; `meta.with_margins = false`.
- "Negar Ver" cruzado: sem `quotes.view` ⇒ sem seletor, sem "ORC-…"/fornecedor no HTML e CSV, `?quote=`/`quote` ignorados; sem `tenders.view` ⇒ sem "PE …" no HTML, rótulo automático e CSV, `?tender_item=`/`tender_item`/`?tender=` ignorados.

### 5.4 Fluxo — `tests/Feature/Calculator/*`

- **Servidor é a fonte da verdade:** `store` com o caso do protótipo grava 15,69 / 4,38 / `true` / versão 1; `preview` devolve os mesmos números no HTML; o HTML inicial de `index` já traz o resultado do servidor (sem JS).
- Validação: cada linha da 3.3 (inclusive soma = 100% e final fora do limite) com `old()` preservado.
- Origem orçamento: pré-preenche 11,20 · 0,80 (dica "R$ 320,00 ÷ 400 un") · tributo do orçamento · 400 un · item/ref quando visível; frete do orçamento 0 ⇒ 0; frete **nulo** ⇒ vazio + aviso; frete 100,00 ÷ 3 un ⇒ 33,33; orçamento aguardando ⇒ ignorado + aviso.
- Origem item: ref = `reference_price`, quantidade e produto do item; item sem `reference_price` ⇒ ref vazia.
- Salvar como nova mantém a origem; corrigir (`update`) recalcula e audita `updated` com antes/depois; retrato: corrigir a devolutiva do orçamento depois não muda a simulação.
- Lista: filtros veredito/origem/edital/período/busca por "ORC-0234" e "234", paginação com query string, ordem.
- CSV: BOM, `;`, vírgula decimal, fórmula neutralizada, colunas condicionais (3.6/3.7), `price_simulations.exported`.
- Exclusão: simulação apagada e auditada; **orçamento**, **produto**, **item de edital** (remover ou trocar produto em `syncItems`) e **edital** com simulação ⇒ bloqueados com as mensagens da 2.6; FKs `restrict` impedem exclusão direta (teste de banco); `reference_price` editável em item travado.
- Auditoria: toda escrita com `company_id` certo; `preview` e `index` não geram linha.
- Arquitetura: rotas com `auth`, `company`, `can:`; export com `throttle:exports`; `PriceSimulation` com `BelongsToCompany` + `GuardsDeletion`; campos da 2.3 fora do `$fillable`; controllers sem `DB`/`Storage`.
- Seed: contagens A/B, idempotente, resultados = `PriceCalculator`.
- **JS (Vitest):** vetores 5.1; contrato do componente `priceCalculator` (getters usados no Blade existem; sem margem quando `data-show-margins="0"`).

---

## 6. Critérios de aceite (verificáveis)

| # | Critério | Como verificar |
|---|---|---|
| A1 | Suíte verde | `php artisan test` sem `skip`, `npx vitest run`, `vendor/bin/pint --test` |
| A2 | Migrations reversíveis | `migrate:fresh --seed` → `migrate:rollback --step=2` → `migrate` (SQLite; MySQL no `hostinger-dev`) |
| A3 | Fórmula e arredondamento | vetores 5.1 verdes **no PHP e no JS com o mesmo arquivo**; com 11,20 · 0,80 · 8,5 · 15 · 17,90 a tela mostra 15,69, 4,38, 24,47% e "Compensa", ao vivo e depois de salvar |
| A4 | Validação | 50% + 50% mostra "Tributo + margem precisam somar menos de 100%." ao vivo e o servidor recusa o POST forçado (curl/DevTools) |
| A5 | Servidor decide | POST com `final_price` adulterado grava o valor calculado; página sem JS calcula pelo botão "Calcular" |
| A6 | "Como o cálculo é feito" | as 3 etapas com os números da tela (protótipo), acompanhando a digitação |
| A7 | Origens | "Simular" no comparativo do M3 (ORC-0234) abre com 11,20 · 0,80 · 12% · 400 un · PE 045 item 1 · ref 17,90; "Simular" no item 1 do PE 045 abre com ref e 400 un |
| A8 | Salvas | salvar, abrir, corrigir, salvar como nova, excluir; lista com filtros e as 4 do seed |
| A9 | Margens | Operador (`a2`) usa e salva, vê veredito e **não** vê margem líquida em nenhuma tela; Gestor vê; CSV com margem só com `financials.export` |
| A10 | Isolamento | `PriceSimulationsIsolationTest` verde com inventário; UUID da B ⇒ 404 / calculadora em branco |
| A11 | Exclusão segura | orçamento, produto, item e edital usados em simulação não saem (mensagens 2.6) |
| A12 | Auditoria | criar, corrigir, excluir, exportar e bloqueios geram linha com `company_id` certo; prévia não |
| A13 | Responsivo | QA em **390, 768, 1440 px** contra `Calculadora` e `Resp19Calculadora`: entradas em 1/2 colunas, resultado e fórmula abaixo no celular, cards na lista, Salvar fixo, alvos ≥ 44 px, sem rolagem horizontal, sem violação de CSP no console |
| A14 | Tradução e dependências | `TranslationKeysTest` verde; nenhum pacote novo; `composer audit` e `npm audit --audit-level=high` limpos |

---

## 7. Decisões deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | Cálculo em inteiros (centavos, bp, milésimos), meio-para-cima simétrico, uma vez por saída; entradas nunca arredondadas | Exato, sem bcmath, idêntico no PHP e no JS (`BigInt`); o usuário confere à mão. |
| D2 | % da margem líquida sobre o R$ já arredondado; veredito pelo % arredondado a 2 casas (`≥`) | O veredito bate com o que está na tela (P4). |
| D3 | Mesmo arquivo de vetores para Pest e Vitest | Duas implementações (servidor decide, front mostra ao vivo) sem divergir. |
| D4 | Rotas `price-simulations.*` sob `/calculator`; `index` = a ferramenta | Casa com o item de menu já configurado e com o protótipo (o menu abre a calculadora). |
| D5 | Origem fixada na criação | Evita simulação "migrando" de orçamento; "Salvar como nova" cobre o caso. |
| D6 | Simulação salva é retrato; `calculation_version` gravado | Histórico não muda sozinho; mudança de regra futura não reescreve o passado. |
| D7 | `net_margin` em R$/unidade; % não gravado | % pode passar de ±999,99% (referência pequena); recalculado sem perda a partir das colunas. |
| D8 | Rótulo automático montado na exibição, não gravado | Não vaza edital/orçamento para quem não vê o módulo. |
| D9 | Página nasce com o resultado do servidor; `preview` sem JS | SPEC 5 (o servidor decide); funciona sem JS como os outros módulos. |

## 8. Perguntas para o diretor de TI

| # | Pergunta | Padrão proposto se não houver resposta |
|---|---|---|
| P1 | Sem "Ver" em **Margens**, o que some na calculadora? | Como na 3.6: some a **margem líquida** (R$/%, unitária e total), o R$ da fatia "Margem" e os números das etapas 2–3; ficam entradas, valor final, tributo e **veredito**. CSV com margem exige `financials.export`. Ciente de que a margem é derivável das entradas (mínimo de exposição, não sigilo). Alternativa estrita: calculadora exige `financials.view` e o Operador padrão perde a Calculadora. |
| P2 | Frete na calculadora: **por unidade** (protótipo) ou total do pedido? | Por unidade; vindo do orçamento = frete total ÷ quantidade do pedido, arredondado ao centavo, com a dica "R$ 320,00 ÷ 400 un". |
| P3 | Arredondar o valor final **meio-para-cima** (pedido) ou **para cima** (garante a margem em preços baixos — caso R$ 1,47 da 2.1)? | Meio-para-cima, documentado e com o caso-limite fixado em teste. |
| P4 | Veredito pelo % **arredondado a 2 casas** (o que a tela mostra) ou pelo valor exato? | Arredondado (D2): "15,00% ≥ 15,00% → Compensa" nunca contradiz a tela. |
| P5 | De onde vem o **preço de referência do item**? `tender_items` não tem valor. | Nova coluna `tender_items.reference_price` (nullable, "Valor de referência unitário"), editável no formulário de itens do M2 e não travada pelo resultado. Se cortado (1.4), usa a referência da última simulação salva do item. |
| P6 | Pré-preencher o tributo com `quotes.tax_pct`? Ele é o tributo **destacado pelo fornecedor** (compra), não o da venda. | Sim (pedido), com a dica "destacado pelo fornecedor — confira o tributo da sua venda". O tributo padrão da empresa entra no M6. |
| P7 | Simulação bloqueia a exclusão do orçamento/produto/item/edital (como previsto no M3), ou a simulação vira avulsa (`nullOnDelete`)? | Bloquear (mesma linha do P4 do M3: histórico não se apaga). |
| P8 | Colunas fora da SPEC 4: `title`, `tender_item_id`, `quantity`, `calculation_version`, `created_by`, `updated_by`; `net_margin` = R$ por unidade; `tender_items.reference_price`. Atualizar a SPEC? | Sim, o diretor atualiza a SPEC 4 ao aceitar o plano. |
| P9 | Nome das rotas: o plano do M3 cita `calculator.create`; o menu já usa `price-simulations.index`. | Usar `price-simulations.index?quote=` e ajustar o M3 na implementação (3.1). |

## Respostas do diretor de TI (29/11/2026)

| # | Resposta |
|---|---|
| P1 | Aprovado o padrão (some a margem líquida e os números das etapas 2–3; veredito continua). A alternativa estrita fica registrada; reavaliar com o cliente. |
| P2 | Aprovado: frete por unidade, com a dica do rateio quando vier do orçamento. |
| P3 | **Diferente do padrão: arredondar o valor final PARA CIMA (teto ao centavo).** O objetivo da calculadora é garantir a margem; um preço que, ao ser usado como referência, dá "Não compensa" confunde o usuário. As demais saídas (margem líquida, %) continuam meio-para-cima. Fixar o caso R$ 1,00 / 17% / 15% em teste (final R$ 1,48, "Compensa") e documentar no bloco "Como o cálculo é feito". |
| P4 | Aprovado: veredito pelo % arredondado a 2 casas (o que a tela mostra). |
| P5 | Aprovado: `tender_items.reference_price` (nullable), editável no formulário de itens. |
| P6 | Aprovado com a dica proposta. |
| P7 | Aprovado: bloquear. |
| P8 | Aprovado; SPEC 4 atualizada pelo diretor. |
| P9 | Aprovado: `price-simulations.index?quote=`; o M3 usa esse nome. |

---

## Implementação (02/12/2026)

**Entregue (plano 1.1, sem cortes):** `PriceCalculator` só com inteiros (valor final por `ceilDiv`, decisão P3; demais saídas `roundDiv` meio-para-cima simétrico), acréscimos em `Money`, espelho `resources/js/pricing.js` (BigInt) e componente Alpine CSP `priceCalculator` com cálculo ao vivo; tela com resultado já renderizado pelo servidor (funciona sem JS; botão "Calcular" em `<noscript>` → `preview`); bloco "Como o cálculo é feito" (3 etapas com os números da tela, textos iguais em PHP `PriceExplanation` e JS `explain`); `PriceSimulation` (model, policy, service que recalcula ao salvar e ignora qualquer resultado do cliente), origens por orçamento respondido (frete total ÷ quantidade, meio-para-cima, dica do rateio) e por item de edital (`tender_items.reference_price`, editável no formulário de itens do M2, não travado pelo resultado); lista de salvas com filtros, CSV, permissões (Calculadora + "Margens e valores financeiros" por `SimulationVisibility`), auditoria, bloqueios de exclusão (P7) em orçamento, produto, item (remoção e troca de produto) e edital, "Simular" no M3 (a rota agora existe) e por item/resumo no EditalDetalhe, `PriceSimulationFactory` e `PriceSimulationsSeeder` (A: 4, B: 1).

**Desvios e decisões:**
- `tests/Unit/Pricing/PriceCalculatorFixtureTest.php` (diretor): só troquei `base_path()` por `dirname(__DIR__, 2)` no dataset, que roda antes de o app subir. Migrations, fixtures JSON e `lang/pt_BR/price_simulations.php` ficaram como estavam; apenas acrescentei chaves ao lang.
- `PriceVerdict` tem só `WorthIt`/`NotWorthIt`; "Sem veredito" é `null` (como a coluna `worth_it` e os testes do diretor). `PriceInput::fromStrings` só valida as regras da fórmula; os limites de cadastro (99.999.999,99 etc.) ficam no Form Request e, na prévia, em `overLimit()` do JS.
- Sem "Ver Margens" o título da etapa 2 e a regra da etapa 3 usam texto sem a expressão "margem líquida" (`how_margin_title_hidden`, `how_step3_rule_hidden`).
- A barra de composição usa degraus de 5% por classe no HTML e `style.width` via CSSOM no JS (a CSP `style-src 'self'` bloqueia o atributo `style`); o selo do veredito troca `className` direto para não somar ao tom renderizado pelo servidor.
- Seed: o item "Luva nitrílica" está no PE 088/2026 (o PE 112 não tem esse produto); `reference_price` preenchido nos itens 1 e 2 do PE 045, no PE 088 item 1 e no PE 201 item 1 (B).
- Testes de M1/M2/M3 ajustados porque a rota `price-simulations.index` passou a existir: `NavigationTest` (Calculadora aparece), `QuotesPermissionTest` (sem rota falsa), `QuoteAnswerTest` e `QuoteComparisonPageTest` ("Simular" visível a quem vê a Calculadora) e `M01IsolationQaTest` (simulação entra na varredura).
- O seletor "Partir de um orçamento", "Salvar como nova" e o resumo no EditalDetalhe entraram (nada foi cortado). O resumo do edital mostra só contagens, nunca margem.

**Verificação:** `php artisan test`, `npx vitest run`, `vendor/bin/pint --test`, `npm run build`, `migrate:fresh --seed` e rollback de `--step=2` seguido de `migrate` (SQLite). Conferido em Chrome headless a 390 e 1440 px (sem rolagem horizontal, sem erro de CSP no console, cálculo ao vivo e bloqueio de "Salvar" com 50% + 50%). Prints apagados. MySQL (`hostinger-dev`) e 768 px não foram exercitados nesta sessão.

## Aceite (02/12/2026)

**Aceito pelo diretor de TI.** Revisão única: aprovado com correções (0 alta, 1 média, 6 baixas); REV4-01 a 04 corrigidas pelo diretor, REV4-05 a 07 no backlog (ver `M04-revisao.md`). 1139 testes Pest e 46 Vitest passando. Pendente fora do ambiente: migrations no MySQL e conferência em 768 px.
