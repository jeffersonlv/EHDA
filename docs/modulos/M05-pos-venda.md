# M05 — Resultado e pós-venda

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. Resultado por item, empenho, compra, nota fiscal e relatório de margens estão no código (`TenderResultService`, `CommitmentNoteService`, `PurchaseService`, `InvoiceService`, `PostSaleReport`). Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015, revisão de 02/12/2026) · **Data:** 2026-12-02 · **Situação:** plano para revisão do diretor de TI (perguntas na seção 8)
- **Linha do roadmap (SPEC 8):** resultado por item, empenho com itens, compra por item, NF, margem tributada.
- **Base:** M0–M4 aceitos (`master`). Nomes do código real: `Module::PostSale` ("Resultado e pós-venda") e `Module::Financials` ("Margens e valores financeiros", só Ver/Exportar) **já existem** no enum e no `lang/pt_BR/permissions.php`; `CompanyScopedPolicy`, `PermissionResolver`, `@canModule`, `Auditable` (+ `AuditLogger` com mute de eventos de model), `DeletionGuard`/`GuardsDeletion`, `CsvExporter`/`CsvNumber`, `Money` (`roundDiv`, `multiplyMilli`, `scaled`, `percentToBasisPoints`, `quantityToMilli`), `DecimalQuantity`, `SimulationVisibility` (padrão a copiar), `TenderStatusUpdater::refresh(…, 'user')`, `TenderStatusResolver`, `TenderItem::isLocked()`, `TenderService::syncItems`, `components/tenders/{header,tabs}`, `resources/js/pricing.js`, `tests/Fixtures/price-calculator-cases.json` (padrão de fixture do diretor).
- **O que o M2 deixou para o M5 (M02 1.2 e 1.3):** tela de resultado (`tenders.results.edit`, já testada com `Route::has` em `components/tenders/header`), abas Resultado e Pós-venda, bloqueio de exclusão do edital por nota de empenho, e o item REV2-03 (teste de arredondamento de quantidade em item travado).
- **Este plano não contém código de produção.** Código em inglês; textos em pt_BR via `lang/pt_BR/post_sale.php` (e `tenders.php` para os acréscimos).
- **Tamanho:** **maior que uma sessão de dev.** Proposta de divisão em **M5a** e **M5b** (1.4); o diretor aprova uma parte por vez. Este arquivo planeja as duas; cada linha traz a marca [a] ou [b].

---

## 1. Escopo e ADRs

### 1.1 Dentro do M5

**[a] M5a — Resultado e empenho**

1. **Informar resultado por item** (ADR-0010): resultado, posição, valor unitário adjudicado, total adjudicado (servidor), "Aplicar a todos os itens", resumo ("Venceu 3 de 6 itens · 2 perdeu · 1 desclassificado · Total adjudicado R$ 16.400,00"), correção posterior, bloqueio por empenho, atualização do status derivado do edital via `TenderStatusUpdater` (trigger `user`).
2. **Aba Resultado** (resumo por item + histórico) e **aba Pós-venda** com a tela **bloqueada** sem item vencido (`EditalPosVendaBloqueado`).
3. **Nota de empenho com itens** (`commitment_notes`, `commitment_note_items`): só itens `won` do mesmo edital e da mesma empresa; quantidade empenhada somando empenhos ≤ quantidade vencida; vários empenhos por edital; valor do empenho calculado pelo servidor.
4. Permissões (`post_sale` + Ver do módulo Editais), isolamento A × B (e A × A' nas rotas aninhadas), auditoria, bloqueios de exclusão (edital com empenho; empenho com compra/NF — este último só ativo no M5b), CSV de resultado/empenho **opcional** (1.4).
5. Seed (PE 112 com resultado e empenho; PE 103 bloqueado; PE 045 pendente para a tela de resultado) e fixture de cálculos (seção 5.1).

**[b] M5b — Compra, nota fiscal e margem**

6. **Compra por item de empenho** (`purchases`): fornecedor, orçamento (opcional), data, valor unitário, frete, prazo de entrega, tributo estimado.
7. **Nota fiscal por empenho** (`invoices`, `invoice_items`): número, data, valor, tributo real por item.
8. **Margem por item de empenho** (bruta, calculada, tributada) e **consolidada por edital**, com fórmulas normativas em centavos (2.1), diferença entre tributo estimado e real, estado dos 4 passos do pós-venda (stepper).
9. **Visibilidade financeira** (3.6): "Margens e valores financeiros" esconde valores de compra, tributo e margens em telas, CSV e auditoria de leitura; dados de Fornecedores/Orçamentos seguem o "Ver" do respectivo módulo.
10. CSV do pós-venda, bloqueios de exclusão em fornecedor, orçamento e empenho, estado completo do seed.

### 1.2 Fora do M5

| Item | Destino |
|---|---|
| Anexos: PDF do empenho, XML/PDF da NF (campos "Arquivo" e "XML / PDF da NF" do protótipo) | _Superado em 02/01/2027:_ feito no A03 (`AttachmentService`, com validação de tipo real de arquivo via `AttachmentFile`). |
| Rascunho de NF ("Salvar rascunho") | Fora: a NF é registrada com número, data e valor; o tributo real pode ficar em branco até ser informado (P10) |
| Várias NF por empenho / faturamento parcial | Fora do MVP (P10). 1 NF por empenho |
| Compra parcial (quantidade comprada ≠ quantidade empenhada) e várias compras por item de empenho | Fora do MVP (P6) |
| Atualizar a "margem calculada" quando a simulação muda | Fora: o tributo estimado é gravado na compra (retrato, como D6 do M4) |
| Indicadores no dashboard, e-mail de resultado pendente, tela de auditoria | M6 |
| Consulta automática de resultado em portais (ADR-0004, evolução futura) | Fora |
| Tributo padrão da empresa (`companies.settings`) | M6 |

### 1.3 ADRs

| ADR | Status | Uso no M5 |
|---|---|---|
| 0010 Resultado por item | Aceita | Resultado por item; status derivado; pós-venda com ≥ 1 item vencido; `commitment_note_items` só `won`; compra e margem por item de empenho; NF e margem tributada por empenho; consolidação por edital. |
| 0004 Status automático | Aceita | A tela de resultado resolve o `status_pending`; usa `TenderStatusUpdater` (nunca grava `status` à mão). |
| 0012 Permissões | Aceita | `Module::PostSale` (5 ações) + `Module::Financials` (Ver/Exportar): seção 3.6. |
| 0003 Isolamento | Aceita | `BelongsToCompany` + `HasPublicUuid` em todas as tabelas novas; 404 entre empresas; UUIDs do corpo resolvidos no escopo da empresa. |
| 0007 Calculadora | Aceita | O tributo estimado vem (prefill) da última simulação do item; fórmulas de arredondamento do M4. |
| 0008 Orçamentos, 0005 Fornecedor | Aceitas | Compra aponta fornecedor e orçamento respondido do mesmo produto. |
| 0009 Responsivo | Aceita | Seção 4 (`Resp08`, `Resp09`, `Resp10`). |
| 0013, 0014, 0002, 0015 | Aceitas | UX; sem serviço externo; stack; processo enxuto (revisão de 02/12). |

**Nenhum ADR em "Proposta" é usado. Nada bloqueado.**

### 1.4 Ordem de trabalho, divisão e corte

**Estimativa (unidade: o M4 = 1,0 ≈ 340 mil tokens; incerteza de ±30%):** resultado 0,5; empenho 0,6; compra 0,4; NF 0,4; margem + visibilidade 0,5; CSV + bloqueios + seed + testes transversais 0,4 ⇒ **≈ 2,8 M4**. Em uma sessão estoura o orçamento; por isso a divisão:

| Parte | Conteúdo | Estimativa | Entrega que o usuário percebe |
|---|---|---|---|
| **M5a** | itens 1–5 de 1.1 | ≈ 1,1 M4 (≈ 370 mil) | Informar resultado e liberar o pós-venda; registrar empenhos dos itens vencidos |
| **M5b** | itens 6–10 de 1.1 | ≈ 1,7 M4 (≈ 580 mil) — **se passar de 1,3 M4 no meio, cortar o CSV e o estado completo do seed para um M5c (≈ 0,3)** | Compra, NF, margem por item e consolidada |

O M5a termina em estado utilizável e aceitável sozinho (as seções do pós-venda que dependem do M5b aparecem só quando as rotas existirem, padrão `Route::has` do D9 do M0/M2). O M5b depende do M5a aceito.

**Ordem do M5a:** (1) `Money`/classes puras de cálculo do resultado e do empenho + fixture + testes (não corta); (2) migrations, models, policies, rotas, isolamento; (3) serviço e tela de resultado + status; (4) aba Pós-venda (bloqueada/estado) + empenho; (5) bloqueios de exclusão e `isLocked` (não corta); (6) histórico do resultado (corta primeiro: P15); (7) CSV de editais com colunas de resultado (corta: vai para o M5b).

**Ordem do M5b:** (1) `MarginCalculator` puro + fixture + testes (não corta); (2) migrations, models, policies, rotas, isolamento; (3) compra; (4) NF; (5) tela de margens + stepper; (6) visibilidade financeira completa + testes de matriz (não corta); (7) bloqueios de exclusão (não corta); (8) CSV; (9) seed completo.

---

## 2. Banco de dados, cálculo e regras

### 2.1 Regras de cálculo e arredondamento (normativas)

Tudo em **inteiros**, como no M4 (2.1): dinheiro em **centavos**, percentuais em **bp** (centésimos de ponto percentual; 9,25% = 925; 100% = 10 000), quantidade em **milésimos**. Sem `float`, sem bcmath. Usar **somente** `Money::multiplyMilli`, `Money::roundDiv`, `Money::scaled`, `Money::percentToBasisPoints`, `Money::quantityToMilli` (já existem e já têm teste). `roundDiv` = meio-para-cima **simétrico** (−312,5 → −313). **Nenhuma regra nova de arredondamento é criada**: vale a do M4. Não há `ceilDiv` no M5.

**Entradas nunca são arredondadas.** Mais casas que a coluna aceita (`decimal:0,2` para dinheiro e %, `decimal:0,3` para quantidade) é erro de validação. Só as **saídas** abaixo são arredondadas, **uma vez cada**, na ordem indicada.

Notação: `q` = quantidade em milésimos; `p` = valor unitário em centavos.

| # | Grandeza | Fórmula (inteiros) | Observação |
|---|---|---|---|
| R1 | **Total adjudicado** do item vencido | `awarded_total = multiplyMilli(awarded_unit_price, q_item)` | `q_item` = `tender_items.quantity`. Gravado pelo servidor; qualquer total vindo do cliente é ignorado. |
| R2 | **Valor do item de empenho** `S` (venda) | `S = multiplyMilli(unit_price, q_empenho)` | `S ≥ 1` centavo (senão erro "O valor do item não pode ser zero."). |
| R3 | **Valor do empenho** | `amount = Σ S` dos itens (soma de valores **já arredondados**) | `commitment_notes.amount` gravado pelo servidor (P4). Soma ≤ 999 999 999 999,99 (limite de `decimal(14,2)`), senão erro. |
| R4 | **Produto comprado** `P` | `P = multiplyMilli(unit_cost, q_empenho)` | A compra usa a quantidade do item de empenho (P6). Não é gravado: calculado na leitura (D6). |
| R5 | **Custo** `C` | `C = P + freight` | `freight` = frete **total** da compra, em centavos. |
| R6 | **Margem bruta** `G` (pode ser negativa) | `G = S − C` | |
| R7 | **Percentual** de qualquer margem `X` sobre a venda | `pct(X) = roundDiv(X × 10 000, S)` em bp, **calculado sobre o valor monetário já arredondado**; exibido com 2 casas ("32,79%") | Igual ao M4 (D2): o usuário confere com os números da tela. |
| R8 | **Tributo estimado** | `T̂ = roundDiv(S × t̂, 10 000)`; **margem calculada** `Mc = G − T̂` | `t̂` = `purchases.estimated_tax_pct` em bp; nulo ⇒ margem calculada indisponível ("—"). |
| R9 | **Tributo real** | `R = roundDiv(V × r, 10 000)` com `V = invoice_items.amount`; **margem tributada** `Mt = G − R` | `V` é o valor do item na NF e **é igual a `S` do momento do registro** (gravado pelo servidor; o empenho fica travado depois da NF, 3.3); `r` = `invoice_items.tax_pct` em bp; nulo ⇒ margem tributada indisponível. |
| R10 | **Consolidado do edital** (por métrica) | Somas de valores monetários **por item, já arredondados** (nunca recalcular imposto sobre a soma): `ΣS`, `ΣC`, `ΣG`, `ΣT̂`, `ΣMc`, `ΣR`, `ΣMt`; percentual = `roundDiv(Σ × 10 000, ΣS)` com `ΣS` **dos itens que entram na métrica** | Conjuntos: **A** = itens de empenho com compra (margem bruta); **B ⊆ A** com `t̂` (calculada); **C ⊆ A** com `r` (tributada). Cada linha de total mostra "N de M itens". |
| R11 | **Tributo efetivo** do consolidado | `roundDiv(ΣT × 10 000, ΣS)` (estimado sobre B, real sobre C) | Só informativo ("9,25% contra 8,50%"). |
| R12 | **Diferença** real × estimada | `Δ = ΣMt − ΣMc` e `Δpp = pct(ΣMt) − pct(ΣMc)` em bp, **só sobre B ∩ C** (mesmos itens nos dois lados) | Se B ∩ C vazio ⇒ "—". |
| R13 | **Quantidade empenhada** | `Σ q_empenho` (todos os empenhos do mesmo `tender_item`) `≤ q_item`, em milésimos inteiros (`DecimalQuantity::toThousandths`) | Na edição, o próprio item de empenho sai da soma. |

**Limites** (nenhum intermediário passa de 2⁶³): valor unitário ≤ 99.999.999,99; quantidade ≤ 9.999.999.999,999; tributo 0–99,99; frete ≤ 99.999.999,99. `multiplyMilli` devolvendo `null` (estouro) ⇒ erro de validação "O valor passa do limite."; nunca exceção nem "—" na gravação. Dentro dos limites, `ΣS` de 300 itens × 10¹⁴ centavos ≈ 3 × 10¹⁶ cabe.

**Formatação:** dinheiro "R$ 1.234,56"; percentual calculado sempre com 2 casas ("23,57%"); percentual digitado como digitado ("9,25%"); diferença em pontos percentuais com sinal ("−0,75 p.p."). Entrada aceita "11,20", "1.234,56" e "11.2" (mesma regra de `Money::parse`).

**Exemplo completo (PE 112, protótipo, em centavos):**

| Item | `S` | `P` | frete | `C` | `G` | `pct(G)` | `T̂` (8,5%) | `Mc` / pct | `R` (9,25%) | `Mt` / pct |
|---|---|---|---|---|---|---|---|---|---|---|
| 1 Luva (600 × 46,00; compra 29,50) | 2 760 000 | 1 770 000 | 85 000 | 1 855 000 | 905 000 | 3 279 | 234 600 | 670 400 / 2 429 | 255 300 | 649 700 / 2 354 |
| 2 Álcool (1 200 × 17,50; compra 11,25) | 2 100 000 | 1 350 000 | 60 000 | 1 410 000 | 690 000 | 3 286 | 178 500 | 511 500 / 2 436 | 194 250 | 495 750 / 2 361 |
| **Consolidado** (A = B = C = 2 de 2) | 4 860 000 | | | 3 265 000 | 1 595 000 | 3 282 | 413 100 | 1 181 900 / 2 432 | 449 550 | 1 145 450 / 2 357 |

`Δ = 1 145 450 − 1 181 900 = −36 450` (−R$ 364,50); `Δpp = 2 357 − 2 432 = −75 bp` (−0,75 p.p.); tributo efetivo estimado 850, real 925. Confere com o protótipo (R$ 11.819,00 / R$ 11.454,50 / −R$ 364,50), exceto que o protótipo mostra 1 casa (−0,7 p.p.) e o sistema mostra 2 (−0,75), porque o M4 fixou 2 casas.

### 2.2 Classes de apoio [a]/[b]

- **[a] `App\Support\PostSale\AwardedTotal`** e **`CommitmentArithmetic`** (funções puras, sem banco): R1, R2, R3, R13. Lançam `PostSaleOutOfRange` em estouro ou valor zero.
- **[b] `App\Support\PostSale\MarginCalculator`** — **função pura** (sem banco, sem `auth`): `item(ItemMarginInput): ItemMargin` (R4–R9; campos nulos quando faltam compra, `t̂` ou `r`) e `consolidate(list<ItemMargin>): ConsolidatedMargin` (R10–R12, com os conjuntos A/B/C e as contagens). `ItemMarginInput`/`ItemMargin`/`ConsolidatedMargin` são objetos `readonly`.
- **[b] `App\Support\PostSale\PostSaleProgress`** — pura: estado dos 4 passos (stepper), regras em 2.8.
- **[b] `App\Support\PostSale\PostSaleVisibility::for(User)`** — ponto único (lê o `PermissionResolver` uma vez): `postSale` (view), `financials` (`financials.view`), `financialsExport`, `suppliers`, `quotes`, `calculator`, `products`. Views, CSV e prefill só consultam este objeto (padrão `SimulationVisibility`).
- **Serviços** (`App\Services\PostSale\`): **[a]** `TenderResultService::inform(Tender, array $rows, User)`, `CommitmentNoteService::save(...)`/`delete(...)`; **[b]** `PurchaseService`, `InvoiceService`, `PostSaleReport` (monta os dados da tela e do CSV de uma vez, com eager load — sem N+1). Todos transacionais, com `lockForUpdate` nas linhas de `tender_items` envolvidas (regra R13 contra duas gravações simultâneas). Controllers não usam `DB`/`Storage` (teste de arquitetura).
- **Enums novos:** nenhum além de `PostSaleStep` (`commitment`, `purchase`, `invoice`, `margin`) e `StepState` (`pending`, `in_progress`, `done`) **[b]**; `TenderItemResult` e `TenderStatus` já existem.
- **Front:** `resources/js/pricing.js` já tem `multiplyMilli`, `parseMoney`, `formatMoney`; o componente Alpine CSP `resultForm` [a] só usa essas funções para o **total adjudicado ao vivo** e para o resumo (conveniência; o servidor decide). **Não há motor de margem no JS** (as margens são calculadas só no servidor), o que evita uma segunda implementação.

### 2.3 Migrations [a]

`2026_12_03_000001_create_commitment_notes_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid` | | `HasPublicUuid` |
| `company_id` | foreignId → `companies` `cascadeOnDelete` | `BelongsToCompany` |
| `tender_id` | foreignId → `tenders` **`restrictOnDelete`** | rede de segurança do bloqueio de exclusão do edital |
| `number` | string(40) | único por edital: `unique(tender_id, number)` |
| `issued_at` | date | |
| `amount` | decimal(14,2) | **R3, gravado pelo servidor** (fora do `$fillable`) |
| `created_by`, `updated_by` | foreignId nullable → `users` `nullOnDelete` | |
| timestamps | | |

Índices: `index(company_id, issued_at)`, `index(tender_id)`.

`2026_12_03_000002_create_commitment_note_items_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | como acima |
| `commitment_note_id` | foreignId → `commitment_notes` `cascadeOnDelete` | |
| `tender_item_id` | foreignId → `tender_items` **`restrictOnDelete`** | só item `won` **do mesmo edital** (serviço, 3.3) |
| `quantity` | decimal(14,3) | > 0 |
| `unit_price` | decimal(14,2) | > 0; pré-preenchido com `awarded_unit_price` (P4) |

`unique(commitment_note_id, tender_item_id)` (o mesmo item uma vez por empenho; o mesmo item em empenhos diferentes é permitido: R13). `index(tender_item_id)`, `index(company_id)`. O total do item **não** é gravado (calculado por R2).

**Sem coluna nova em `tender_items`**: as colunas de resultado já existem (M2).

### 2.4 Migrations [b]

`2026_12_04_000001_create_purchases_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | |
| `commitment_note_item_id` | foreignId → `commitment_note_items` `restrictOnDelete`, **`unique`** | 1 compra por item de empenho (P6) |
| `supplier_id` | foreignId → `suppliers` `restrictOnDelete` | mesma empresa |
| `quote_id` | foreignId nullable → `quotes` `restrictOnDelete` | orçamento **respondido** e do **mesmo produto** do item |
| `purchased_at` | date | |
| `unit_cost` | decimal(14,2) | > 0. **Substitui `product_amount` da SPEC 4** (R4 calcula; P11) |
| `freight` | decimal(14,2) | ≥ 0, **total** da compra ("0" = incluso) |
| `delivery_days` | unsignedSmallInteger nullable | 0–999 |
| `delivery_due_at` | date nullable | `purchased_at + delivery_days`, gravado pelo servidor; nulo se sem prazo |
| `estimated_tax_pct` | decimal(5,2) nullable | 0–99,99; tributo da simulação (R8) |
| `created_by`, `updated_by`, timestamps | | |

Índices: `index(company_id, purchased_at)`, `index(supplier_id)`, `index(quote_id)`. **A coluna `margin` da SPEC 4 não é criada** (margem é calculada, D6/P11).

`2026_12_04_000002_create_invoices_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | |
| `commitment_note_id` | foreignId → `commitment_notes` `restrictOnDelete`, **`unique`** | 1 NF por empenho (P10) |
| `number` | string(40) | |
| `issued_at` | date | |
| `amount` | decimal(14,2) | "Valor da NF", digitado; **aviso, não erro**, se diferir de `commitment_notes.amount` |
| `created_by`, `updated_by`, timestamps | | |

`2026_12_04_000003_create_invoice_items_table.php`: `id`, `uuid`, `company_id`, `invoice_id` (`cascadeOnDelete`), `commitment_note_item_id` (`restrictOnDelete`), `amount` decimal(14,2) (**R2 no registro, gravado pelo servidor**), `tax_pct` decimal(5,2) **nullable** (tributo real; nulo = a informar); `unique(invoice_id, commitment_note_item_id)`. As colunas `tax_estimated`, `tax_actual` e `taxed_margin` da SPEC 4 **não são criadas** (R8–R10 calculam).

Todas reversíveis (`down` na ordem inversa). Casts: decimais como string (`decimal:2`/`decimal:3`), nunca `float`. Fora do `$fillable`: `company_id`, `tender_id`, FKs, `amount`, `delivery_due_at`, `created_by`, `updated_by`.

### 2.5 Models e relações

- `CommitmentNote` (`BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion`): `tender()`, `items()` (`CommitmentNoteItem`), `invoice()` [b] (hasOne), `creator()`; `deletionBlockers()` [b]: "Há compras registradas nos itens" / "Há nota fiscal registrada" (no M5a: `[]`).
- `CommitmentNoteItem` (`BelongsToCompany`, `HasPublicUuid`): `note()`, `tenderItem()`, `purchase()` [b], `saleCents()` (R2, `null` em estouro).
- `Tender` acrescenta `commitmentNotes()`, `commitmentNoteItems()` (hasManyThrough, base do `scopeBindings` das rotas aninhadas), `hasWonItems()`; **`deletionBlockers()` ganha** "Edital com N notas de empenho." (`post_sale.blockers.tender`).
- `TenderItem` acrescenta `commitmentNoteItems()`, `wonQuantityMilli()`, `empenhadoMilli()`, `isWon()`.
- [b] `Purchase` (`BelongsToCompany`, `HasPublicUuid`, `Auditable`): `commitmentNoteItem()`, `supplier()`, `quote()`; `Invoice` e `InvoiceItem` idem; `Supplier::deletionBlockers()` ganha "Usado em N compras."; `Quote::deletionBlockers()` ganha "Usado em N compras." (o bloqueio de simulação do M4 continua).
- Auditoria: ver 3.5.

### 2.6 Regras do resultado (servidor) [a]

Aplicadas por `TenderResultService::inform` (transação; trava as linhas dos itens do edital):

1. **Só depois da sessão:** se `session_at` ainda não passou, a tela mostra "A sessão ainda não ocorreu" e a gravação é recusada (P2).
2. Linhas identificadas pelo **UUID do item**; o item precisa ser **deste edital** (senão erro de validação; nunca 404 por corpo). Itens que não vierem no corpo ficam como estão.
3. Por resultado: `won` ⇒ `awarded_unit_price` obrigatório (> 0, R1 calcula o total) e `position` opcional (vazio ⇒ 1); `lost` ⇒ `position` opcional (1–999), sem valores; `disqualified`, `ineligible`, `challenged` ⇒ sem posição e sem valores (o servidor **zera** os campos que não se aplicam, ignorando o que vier do cliente); `pending` ⇒ limpa tudo, inclusive `result_informed_*` ("desinformar").
4. **Correção:** o resultado pode mudar a qualquer momento **exceto** sair de `won` quando o item tem linha em nota de empenho (erro: "O item N tem nota de empenho. Remova-o do empenho antes de mudar o resultado."). Preço e posição de item `won` com empenho podem ser corrigidos (o empenho tem preço próprio).
5. `result_informed_at`/`result_informed_by` só mudam nas linhas **alteradas** (linhas iguais ao estado atual não geram escrita nem auditoria).
6. **"Aplicar a todos"**: atalho de tela. Com JS, o Alpine preenche os selects; sem JS, é um botão que reenvia a tela com `apply_all` e o servidor **só reexibe** (não grava) com todos os itens elegíveis no resultado escolhido (itens travados por empenho ficam de fora). Com "Venceu", os preços continuam obrigatórios item a item.
7. Ao final, `TenderStatusUpdater::refresh($tender, now, 'user')` (um `status_changed` se mudou). O pós-venda abre com ≥ 1 item `won` (ADR-0010), mesmo com itens pendentes.
8. Os eventos de model de `TenderItem` ficam **mudos** durante a gravação (mute do `AuditLogger`) e o serviço grava **um** `tenders.results_informed` (3.5), evitando N linhas de auditoria por clique.

### 2.7 Regras do empenho [a] e da compra/NF [b]

**Empenho** (`CommitmentNoteService::save`):
- Só para edital com ≥ 1 item `won` (senão a tela é a bloqueada e o POST dá erro de validação).
- Cada linha: `tender_item` (UUID) deve existir **na empresa**, ser **deste edital** e estar `won`; `quantity` e `unit_price` obrigatórios; sem item repetido na mesma nota; mínimo 1 linha; máximo 300.
- **R13** sob `lockForUpdate` nos `tender_items` envolvidos; mensagem: "Item N: restam X un. para empenhar (vencidas 400, já empenhadas 300)." Quantidade não é arredondada: > 3 casas = erro.
- `unit_price` ≠ `awarded_unit_price` gera **aviso** ao salvar (não bloqueia; P4).
- Número único por edital ("Já existe um empenho com este número neste edital.").
- **Travas:** item de empenho com **compra** não muda `quantity` nem sai da nota (`unit_price` pode mudar); nota com **NF** não muda itens nem preços (só número e data) — erros explicando. A nota **só é excluída** sem compras e sem NF nos seus itens.

**Compra** (`PurchaseService::save`) [b]: exige empenho do mesmo edital da rota; fornecedor e orçamento resolvidos por UUID **no escopo da empresa**; orçamento `answered` e do mesmo produto do item (senão "O orçamento é de outro produto."); `delivery_due_at` = `purchased_at` + `delivery_days`; `estimated_tax_pct` pré-preenchido com o tributo da **simulação mais recente** (`created_at desc, id desc`) do `tender_item` quando o usuário tem `calculator.view`, editável (P8); com orçamento escolhido, pré-preenche `unit_cost` = `quote.price` e `delivery_days` = `quote.lead_time_days`, e o frete = `roundDiv(quote.freight × q_empenho, reference_quantity)` em centavos **sugerido e editável** (mesma regra do rateio do M4); tudo editável.

**NF** (`InvoiceService::save`) [b]: uma por empenho; `invoice_items` criados para **todos** os itens do empenho com `amount` = R2 no momento do registro; `tax_pct` por item (nulo permitido); depois da NF o empenho fica travado (acima). "Aplicar a todos" no tributo real copia o valor do primeiro item (Alpine; conveniência).

### 2.8 Estado dos passos (stepper) [b] — `PostSaleProgress`

| Passo | Pendente | Em andamento | Concluído |
|---|---|---|---|
| 1 Nota de empenho | nenhum empenho | existe empenho e algum item `won` não está totalmente empenhado (`Σ q < q_item`) | todo item `won` totalmente empenhado |
| 2 Compra por item | nenhuma compra | algum item de empenho sem compra | todo item de empenho com compra |
| 3 Nota fiscal | nenhuma NF | algum empenho sem NF **ou** algum `invoice_item` com `tax_pct` nulo | todo empenho com NF e todos os tributos informados |
| 4 Margem | passo 2 não concluído | passo 2 concluído e (algum `t̂` ou `r` nulo) | passos 2 e 3 concluídos e todos os `t̂` informados |

O estado usa só **existência** de registros (nunca valores): é seguro mostrar a quem não vê Margens (o passo 4 em si some para eles, 3.6).

### 2.9 Exclusão segura — acréscimos às tabelas dos módulos anteriores

| Registro | Bloqueado quando | Efeito quando permitido | Parte |
|---|---|---|---|
| **Edital** | já bloqueado por resultado informado (M2); **+** "Edital com N notas de empenho." | — (FK `restrict` em `commitment_notes.tender_id`) | [a] |
| **Item do edital** | já bloqueado por `isLocked` (resultado ≠ pending); **+** linha de empenho (FK `restrict`) | — | [a] |
| **Nota de empenho** (novo) | [b] algum item com compra; [b] tem NF | apaga itens (via serviço, antes do delete) e audita | [a] (sem bloqueios) / [b] |
| **Compra** (novo) | nunca (apaga e a margem do item some) | audita | [b] |
| **NF** (novo) | nunca | apaga itens da NF, audita | [b] |
| **Fornecedor** | + compra ("Usado em N compras.") | — | [b] |
| **Orçamento** | + compra | — | [b] |
| **Produto** | indireto (item de edital já bloqueia) | — | — |

Bloqueio ⇒ `{tabela}.delete_blocked` com o motivo. `DeletionGuard` em todas as exclusões.

### 2.10 Factories e seed

- **Factories** (colunas e estados; o resultado derivado sempre pelas classes puras, nunca à mão): `CommitmentNoteFactory` (`forTender(Tender)`, `withItems(…)`), `CommitmentNoteItemFactory`; [b] `PurchaseFactory` (`forItem(CommitmentNoteItem)`), `InvoiceFactory` (`forNote`, `withTax(string)`). `TenderItemFactory::result()` (já existe) passa a aceitar preço/posição.
- **Seed idempotente** (`PostSaleSeeder`, depois de `TendersSeeder`; sem auditoria): empresa A — **PE 112/2026** (2 de 3 itens vencidos: Luva nitrílica 600 × 46,00; Álcool 70% 1.200 × 17,50; o item 3 perdeu) com empenho **2026NE000873** de 02/10/2026 = R$ 48.600,00 [a]; compras da Brilho Sul (29,50, frete 850, 10 dias) e da Limpamais (11,25, frete 600, 7 dias), tributo estimado 8,5%, NF com 9,25% nos dois itens [b]; **PE 103** (nenhum vencido: tela bloqueada, já existente no seed do M2); **PE 045** continua pendente (alimenta a tela de resultado). Empresa B: 1 edital com 1 item vencido e 1 empenho (para os testes e a demonstração de isolamento). O dev confere os números dos editais que o `TendersSeeder` já criou e **não os recria**.

---

## 3. Rotas, controllers, Form Requests e policies

### 3.1 Rotas — `routes/post-sale.php` (acrescentar ao `foreach` de `bootstrap/app.php`)

Grupo `Route::middleware(['auth', 'company'])->prefix('tenders')->name('tenders.')`; `{tender}` por UUID com o escopo da empresa (outra empresa ⇒ **404**). **Todas** as filhas dentro de `Route::scopeBindings()` (SEC1-07 do M2: `{commitmentNote}` é do **edital da URL**; item de outro edital da mesma empresa ⇒ **404**, teste A × A'). Toda rota com `->can(...)` e `$this->authorize(...)` no controller.

| Método | URI | Nome | Autorização | Parte |
|---|---|---|---|---|
| GET | `/{tender}/results` | `tenders.results.show` | `viewResult` | a |
| GET | `/{tender}/results/edit` | **`tenders.results.edit`** | `updateResult` (nome já esperado por `components/tenders/header`) | a |
| PUT | `/{tender}/results` | `tenders.results.update` | `updateResult` | a |
| GET | `/{tender}/post-sale` | `tenders.post-sale.show` | `viewPostSale` — mostra a tela **bloqueada** (200) se não houver item `won` | a |
| GET | `/{tender}/commitment-notes/create` | `tenders.commitment-notes.create` | `create` (`CommitmentNote`) | a |
| POST | `/{tender}/commitment-notes` | `tenders.commitment-notes.store` | `create` | a |
| GET | `/{tender}/commitment-notes/{commitmentNote}/edit` | `tenders.commitment-notes.edit` | `update` | a |
| PUT | `/{tender}/commitment-notes/{commitmentNote}` | `tenders.commitment-notes.update` | `update` | a |
| DELETE | `/{tender}/commitment-notes/{commitmentNote}` | `tenders.commitment-notes.destroy` | `delete` | a |
| GET | `/{tender}/commitment-note-items/{commitmentNoteItem}/purchase/create` | `tenders.purchases.create` | `create` (`Purchase`); se já existe ⇒ redireciona para `edit` | b |
| POST | `/{tender}/commitment-note-items/{commitmentNoteItem}/purchase` | `tenders.purchases.store` | `create` | b |
| GET/PUT/DELETE | `/{tender}/commitment-note-items/{commitmentNoteItem}/purchase/edit` e `/purchase` | `tenders.purchases.edit` / `.update` / `.destroy` | `update` / `update` / `delete`; 404 se não há compra | b |
| GET/POST | `/{tender}/commitment-notes/{commitmentNote}/invoice/create` e `/invoice` | `tenders.invoices.create` / `.store` | `create` (`Invoice`); se já existe ⇒ `edit` | b |
| GET/PUT/DELETE | `/{tender}/commitment-notes/{commitmentNote}/invoice/edit` e `/invoice` | `tenders.invoices.edit` / `.update` / `.destroy` | `update` / `update` / `delete` | b |
| GET | `/{tender}/post-sale/export` | `tenders.post-sale.export` | `export` + `throttle:exports` | b |

`/create`, `/export` antes dos parâmetros. Compra e NF não têm UUID na URL: são alcançadas pelo item de empenho/empenho (já resolvidos no escopo), o que elimina um parâmetro a mais para vazar. Atualizar `components/tenders/tabs`: **Resultado** e **Pós-venda** aparecem só quando as rotas existirem **e** `PostSaleVisibility::postSale`; atualizar `components/tenders/header`: o botão "Informar resultado" passa a exigir `Route::has` **e** `can('updateResult', $tender)`.

### 3.2 Controllers

Finos: autorizam, validam, chamam serviço, devolvem view/redirect com flash.
- `TenderResultController` (`show`, `edit`, `update`) [a]
- `PostSaleController` (`show`, `export` [b])
- `CommitmentNoteController` (`create`, `store`, `edit`, `update`, `destroy`) [a]
- `PurchaseController`, `InvoiceController` [b]

`PostSaleController::show` monta o estado com `PostSaleReport` (eager load; **uma** consulta agregada de totais, sem N+1) e decide entre a tela bloqueada e o fluxo. Com ≥ 1 item `won` mas sem empenho, mostra o passo 1 com botão "Registrar nota de empenho".

### 3.3 Form Requests

Todos: `prepareForValidation` normaliza números pt-BR (`Money::parse`); `ForgetsInput` remove campos que o usuário não pode enviar (3.6); `company_id`, FKs e valores calculados (`amount`, `awarded_total`, `delivery_due_at`) são **ignorados** se vierem. UUIDs de item/fornecedor/orçamento: `exists` **escopado pela empresa do usuário** (nunca por input) e checagem de edital/produto no serviço.

| Request | Regras principais |
|---|---|
| `InformResultRequest` | `items` array required; por linha: `uuid` (uuid), `result` (`TenderItemResult`, inclui `pending`), `position` nullable integer 1–999, `awarded_unit_price` required se `won` (numeric `gt:0` `max:99999999.99` `decimal:0,2`); `apply_all` nullable (só reexibe); regra de sessão passada e de itens do edital no serviço |
| `CommitmentNoteRequest` | `number` required string max 40; `issued_at` required date; `items` required array min 1 max 300; por linha: `tender_item` uuid, `quantity` required numeric `gt:0` `max:9999999999.999` `decimal:0,3`, `unit_price` required `gt:0` `max:99999999.99` `decimal:0,2`; R2/R3/R13 e "mesmo edital, `won`" no serviço (erro no campo da linha) |
| `PurchaseRequest` [b] | `supplier` uuid required; `quote` nullable uuid; `purchased_at` required date; `unit_cost` required `gt:0`; `freight` required `min:0`; `delivery_days` nullable integer 0–999; `estimated_tax_pct` nullable `min:0` `max:99.99` `decimal:0,2`; origem do orçamento e produto no serviço |
| `InvoiceRequest` [b] | `number` required max 40; `issued_at` required date; `amount` required `gt:0` `max:999999999999.99`; `items` array: `commitment_note_item` uuid (do empenho da rota), `tax_pct` nullable `min:0` `max:99.99` `decimal:0,2` (campo **ausente** quando o usuário não vê Margens ⇒ o valor gravado é preservado) |

### 3.4 Policies

- `TenderPolicy` ganha as habilidades `viewResult`/`viewPostSale` (= Ver em **Editais** e Ver em **Resultado e pós-venda**) e `updateResult` (= Ver em Editais e **Editar** em pós-venda). Ordem fixa da base: outra empresa ⇒ **404** antes de 403. A base `CompanyScopedPolicy` ganha um auxiliar `permissionIn(Module, PermissionAction)` para checar um segundo módulo sem duplicar a regra.
- `CommitmentNotePolicy`, `InvoicePolicy`, `PurchasePolicy` herdam `CompanyScopedPolicy` com `module()` = `Module::PostSale`. **`PurchasePolicy` exige também `financials.view`** para `create`/`update`/`delete` (a compra é um registro de valor de compra; P7). `InvoicePolicy` **não** exige: o usuário sem Margens registra número, data e valor, e o tributo real fica em branco.
- Admin da plataforma ⇒ 404 (como M1–M4).

### 3.5 Auditoria

`commitment_notes.{created,updated,deleted}` (`Auditable`) + `commitment_notes.items_synced` (meta: linhas antes/depois com nº do item, quantidade, preço); `tenders.results_informed` (meta: `trigger = user`, por item alterado: nº, de → para, posição, preço adjudicado; eventos de model mudos, 2.6.8) + `tenders.status_changed` (do `TenderStatusUpdater`); [b] `purchases.{created,updated,deleted}`, `invoices.{created,updated,deleted}`, `invoices.items_synced`, `post_sale.exported` (`meta.filters`, `meta.rows`, `meta.with_financials`); `{tenders,suppliers,quotes,commitment_notes}.delete_blocked` com o motivo novo. A auditoria **registra os valores** (rastreabilidade de quem mudou o custo, o tributo ou o preço); a futura tela de auditoria (M6) tem de respeitar "Margens" (anotar no plano do M6).

### 3.6 Visibilidade — "Resultado e pós-venda", "Margens e valores financeiros" e outros módulos [b, exceto a primeira linha]

**Regra do ADR-0012:** sem "Ver" em Margens, **margens e valores de compra** ficam ocultos em todas as telas e exportações. Os valores de **venda** (preço adjudicado, empenho, valor da NF) pertencem ao módulo Resultado e pós-venda (P7).

| Sem... | Tela | CSV | Entrada |
|---|---|---|---|
| **Ver em Resultado e pós-venda** [a] | abas Resultado/Pós-venda e botão "Informar resultado" somem; rotas ⇒ 403 | — | — |
| **Ver em Margens** | **ocultos:** valor unitário, valor do produto e frete da compra, "Custo + frete", tributo estimado e real (% e R$), margem bruta, calculada e tributada (R$ e %), consolidado, diferença; **o passo 4 (Margem)** e a seção 4 inteira não são renderizados. **Visíveis:** empenho (itens, preços, totais), fornecedor\*, orçamento\*, data da compra, prazo de entrega, número/data/valor da NF, passos 1–3 | colunas de valor de compra, tributo e margem fora | `unit_cost`, `freight`, `estimated_tax_pct` e `invoice.items.*.tax_pct` são **removidos** do corpo (`ForgetsInput`) e **o valor existente é preservado**; compra (create/update/delete) ⇒ 403 pela `PurchasePolicy` |
| **Exportar em Margens** (mas com Ver) | vê tudo na tela | colunas de valor de compra, tributo e margem **exigem `financials.export`** | — |
| **Ver em Fornecedores** | nome do fornecedor some ("Fornecedor") na compra; seletor de fornecedor indisponível (compra exige ver Fornecedores para ser **criada**) | coluna fora | `supplier` ignorado na edição |
| **Ver em Orçamentos** | código do orçamento some; seletor some | coluna fora | `quote` ignorado |
| **Ver em Calculadora** | sem prefill do tributo estimado (campo vazio) | — | — |
| **Ver em Produtos** | nome do produto continua (identidade, como M3/M4) | — | — |

\* só com "Ver" no módulo de origem. Na prática o Operador padrão (Resultado e pós-venda ver/criar/editar, **sem** Margens) informa resultado, registra empenhos e a NF (sem tributo), e **não** registra compras; o Gestor faz tudo. A troca para "compra aberta ao Operador com valores só de escrita" é possível, mas fica fora (P7) por exigir campos "só escrita", que o ADR não prevê.

### 3.7 Exportação CSV [b] (e, no M5a, só as colunas de resultado em `tenders.export`, se couber)

`CsvExporter` (BOM, `;`, neutralização de fórmula, `CsvNumber` para números negativos), vírgula decimal sem milhar. **Uma linha por item de empenho** do edital, mesmo `PostSaleReport`: Edital; Empenho; Data do empenho; Item; Produto; Quantidade; Valor unitário (empenho); Total (venda); Fornecedor¹; Orçamento²; Data da compra; Prazo (dias); Entrega prevista; Valor unitário de compra³; Frete³; Custo³; Margem bruta³; Margem bruta (%)³; Tributo estimado (%)³; Margem calculada³; Margem calculada (%)³; NF; Data da NF; Tributo real (%)³; Margem tributada³; Margem tributada (%)³. ¹ Ver Fornecedores; ² Ver Orçamentos; ³ `financials.export`. Margens vazias (itens incompletos) saem em branco, nunca "0". Auditoria `post_sale.exported`.

---

## 4. Telas e responsividade

Comum: `<x-layouts.app>`, `components/tenders/header` e `components/tenders/tabs` (M2) com as abas Resultado e Pós-venda; componentes do M1/M4 (`form/*`, `empty-state`, `form-actions` fixo no rodapé < 1024, `pagination`, `pricing/verdict-badge` como referência de selo); novos `components/post-sale/stepper`, `step-card`, `margin-table`, `result-row`. Nenhum hexadecimal na view; larguras só por classes utilitárias (CSP `style-src 'self'`).

| Tela | Referência | Conteúdo | 390 px | 768 px | 1440 px |
|---|---|---|---|---|---|
| Informar resultado (`tenders.results.edit`) [a] | `EditalResultado`, `Resp08` | Cabeçalho do edital; **Aplicar a todos os itens** (Venceu, Perdeu, Desclassificado, Inabilitado, Impugnado + botão "Aplicar aos N itens" + texto de ajuda); por item: "N. Produto" + "400 galões", **Resultado** (select), **Posição**, **Valor unit. vencedor** (só `Venceu`; senão "Não se aplica"), **Total adjudicado** (ao vivo + servidor); resumo "Venceu 3 de 6 itens · 2 perdeu · 1 desclassificado · Total adjudicado R$ …"; Observação "O pós-venda será liberado para os 3 itens vencidos."; itens travados por empenho com aviso e select desabilitado; Cancelar / **Salvar resultado**. **Página** (não modal; P16) | tela cheia; **aplicar a todos no topo**; um **card por item**; salvar fixo no rodapé | tabela compacta | tabela do protótipo |
| Resultado (aba) [a] | `EditalResultado` (aba), `Resp08` | Faixa de pendente com botão (se `updateResult`); resumo por item (resultado, posição, valores); **Histórico do resultado** (Data, Evento, Por) a partir de `tenders.status_changed`, `tenders.results_informed` e do cadastro (P15) | histórico em cards | tabela | tabela |
| Pós-venda bloqueado [a] | `EditalPosVendaBloqueado`, `Resp09` | "Pós-venda bloqueado: nenhum item deste edital foi vencido" + regra ("pelo menos 1 item com resultado Venceu"; "enquanto houver itens pendentes e nenhum vencido, também fica bloqueado"); botão **Corrigir resultado dos itens** (se `updateResult`); tabela "Resultado dos itens (0 de 5 vencidos)": Item, Quantidade, Resultado, Posição | **explicação primeiro**; um card por item | tabela | tabela |
| Pós-venda (fluxo) [a: passo 1; b: passos 2–4] | `EditalPosVenda`, `Resp10` | **Stepper** (Nota de empenho · Compra por item · Nota fiscal · Margem por item, com estados de 2.8); **1. Nota de empenho — itens vencidos** (um card por empenho: número, data, valor empenhado; tabela Item vencido, Qtde empenhada, Valor unit., Total; total do empenho; "Item 3 (…) perdeu e não entra no pós-venda"; "Nova nota de empenho" enquanto sobrar quantidade); **2. Compra por item vencido** [b] (Item, Fornecedor, Data compra, Qtd × valor unit., Valor produto, Frete, Entrega "10 dias · 15/10", Margem bruta R$ · %; total; botão Registrar/Editar por linha); **3. Emissão de nota fiscal** [b] (Número, Data, Valor da NF, e por item: valor na NF, tributo real %, tributo real R$; total da NF com % efetivo; aviso se o valor difere do empenho); **4. Margem por item e consolidada** [b] (Item, Venda, Custo + frete, Margem bruta, Tributo calc. → real, Margem calculada, Margem tributada; linha **Consolidado** com "N de M itens"; frase "Diferença de −R$ 364,50 no consolidado (−0,75 p.p.): tributo real de 9,25% contra 8,50% das simulações salvas." só quando B ∩ C não é vazio). Passo 4 só com Margens | **stepper vertical**; empenho, compra, NF e margem viram **um card por item vencido** + consolidado; salvar nos formulários fixo no rodapé | cards em 2 colunas | tabelas e stepper horizontal |
| Formulários de empenho, compra e NF [a/b] | trechos de `EditalPosVenda` | Páginas separadas (rotas 3.1), cada uma com resumo do edital no topo e voltando ao pós-venda; empenho: linhas Alpine (`commitmentItems`: item vencido, quantidade, valor unitário, total ao vivo, "restam X" por item) | 1 coluna, linhas em cards | 2 colunas | 2 colunas |

Alvos ≥ 44 px, `inputmode="decimal"`, sem rolagem horizontal, nenhuma requisição externa. Valores iniciais e totais vêm renderizados pelo servidor; o JS só recalcula o que já existe em `pricing.js`.

---

## 5. Testes obrigatórios

Padrão M0–M4: dados de outras empresas criados **antes** do `actingAs`; helpers `memberFor`, `companyAdminFor`, `platformAdmin`, `roleOf`; `PermissionManager` para perfis sob medida; `travelTo`.

### 5.1 Fixture e testes unitários (`tests/Fixtures/post-sale-cases.json`, **gerada pelo diretor de forma independente**)

O diretor gera o arquivo (valores esperados **não** derivados do código do dev), no formato do `price-calculator-cases.json` (entradas como strings do formulário; saídas em centavos/bp/milésimos). Casos propostos (os esperados já conferidos à mão neste plano):

| Grupo | Caso | Entrada | Esperado |
|---|---|---|---|
| `awarded_total` | protótipo item 1 | 17,90 × 400 | 716 000 (R$ 7.160,00) |
| | protótipo itens 2 e 5 | 18,40 × 300; 4,65 × 800 | 552 000; 372 000 (soma dos 3 = 1 640 000, R$ 16.400,00) |
| | meio centavo | 3,33 × 0,5 | 167 |
| | meio centavo (quantidade 12,5) | 0,01 × 12,5 | 13 (12,5 → 13) |
| | estouro | 99.999.999,99 × 9.999.999.999,999 | erro "passa do limite" |
| | valor zero | 0,01 × 0,001 | erro "não pode ser zero" |
| `commitment_quantity` | soma exata | vencida 10; empenhos 6,5 + 3,5 | ok (restam 0) |
| | estoura por 1 milésimo | vencida 10; 6,5 + 3,5 + 0,001 | erro |
| | edição exclui a si mesmo | vencida 10; A 6,5 / B 3,5; A → 7,0 | erro; A → 6,5 ok |
| | decimais | vencida 12,5; 6,25 + 6,25 | ok |
| | > 3 casas | 1,0005 | erro de validação |
| `item_margin` | **PE 112 item 1** | S 27.600,00 (600 × 46,00); compra 29,50; frete 850,00; t̂ 8,5; r 9,25 | P 1 770 000; C 1 855 000; G 905 000 / 3 279; T̂ 234 600; Mc 670 400 / 2 429; R 255 300; Mt 649 700 / 2 354 |
| | **PE 112 item 2** | 1.200 × 17,50; compra 11,25; frete 600,00 | G 690 000 / 3 286; Mc 511 500 / 2 436; Mt 495 750 / 2 361 |
| | meio bp negativo | S 0,32; compra 0,33; frete 0; qtd 1 | G −1; `pct` = **−313** (−312,5) |
| | meio centavo de tributo | S 0,50; t̂ 1% | T̂ = 1 (0,5 → 1) |
| | margem negativa com tributo | S 10,00; compra 11,00; frete 1,00; t̂ 10% | G −200 / −2 000; T̂ 100; Mc −300 / −3 000 |
| | tributo zero | t̂ 0 e r 0 | Mc = Mt = G |
| | sem t̂ / sem r | t̂ nulo; r nulo | Mc nulo; Mt nulo; G calculada |
| `consolidated` | **PE 112** (A = B = C = 2) | itens acima | ΣS 4 860 000; ΣC 3 265 000; ΣG 1 595 000 / 3 282; ΣT̂ 413 100; ΣMc 1 181 900 / 2 432; ΣR 449 550; ΣMt 1 145 450 / 2 357; Δ −36 450; Δpp −75; tributo efetivo 850 / 925 |
| | soma de arredondados ≠ arredondado da soma | 2 itens de S 0,50, t̂ 1%, compra 0,20 | ΣT̂ = **2** (não 1); ΣMc 58; pct 5 800 |
| | conjuntos diferentes | item A completo; item B só com compra | bruto sobre A+B (2 de 2); tributada só sobre A (1 de 2), pct = o do item A (2 354) |
| | Δ só sobre B ∩ C | A com t̂ e r; B só com t̂ | Δ calculada só com A |
| | vazio | nenhuma compra | tudo "—" |
| `progress` | combinações dos 4 passos | tabela 2.8 | estados exatos |

Mais ~25 entradas aleatórias **sem esperado** podem ser geradas pelo Ollama (seção 9); o diretor calcula o esperado de forma independente (Python `Decimal` ou planilha) e fecha o arquivo. O teste Pest que consome a fixture é escrito pelo diretor/dev (`tests/Unit/PostSale/PostSaleFixtureTest.php`), no padrão do `PriceCalculatorFixtureTest`; o grupo `awarded_total` também roda no **Vitest** contra `pricing.js` (`tests/js/postSale.test.js`), com o mesmo arquivo.

Outros unitários: `MarginCalculator` (propriedades: `G = S − C`; consolidado = soma dos itens; mudar a ordem dos itens não muda o resultado); `PostSaleProgress`; `Money::multiplyMilli` com `null` (já coberto no M3).

### 5.2 Isolamento A × B — `tests/Feature/Tenancy/PostSaleIsolationTest.php`

Inventário: toda rota de `routes/post-sale.php` com recurso da empresa B ⇒ **404** (tela de resultado, post-sale, empenho create/store/edit/update/destroy, compra, NF, export); empenho de B inexistente na lista da A; **item de edital de B no corpo** (`tender_item`) ⇒ erro de validação sem revelar existência; fornecedor/orçamento de B no corpo da compra ⇒ erro de validação; **A × A'** (dois editais da mesma empresa): `{commitmentNote}` e `{commitmentNoteItem}` do edital A' sob a URL do edital A ⇒ **404**; item `won` de A' dentro de um empenho do edital A ⇒ erro; **soma R13 não cruza empresas** (mesmo número de item/quantidade em B não conta para A); CSV só da empresa; admin da plataforma ⇒ 404. Varredura de inventário (como `M01IsolationQaTest`): toda tabela nova tem `company_id` e todo model usa `BelongsToCompany`.

### 5.3 Permissões — `tests/Feature/Permissions/PostSalePermissionTest.php`

Matriz de `post_sale` (ver/criar/editar/excluir/exportar) × rotas (403 correto, 200 correto, botões/abas visíveis só quando permitido); **Ver em Editais sem Ver em pós-venda** (abas somem, rota 403) e o inverso (403); Operador padrão (informa resultado, empenha, registra NF sem tributo, **403** em compra); Gestor tudo; ajuste individual permitir/negar; **sem Margens**: corpo de resposta **não contém** nenhum valor de compra/tributo/margem (assert no HTML com valores distintivos), `unit_cost`/`tax_pct` enviados são ignorados e o valor existente **preservado** (edição da NF não zera o tributo real), CSV sem as colunas e, com `financials.view` sem `financials.export`, também sem elas; sem Ver em Fornecedores/Orçamentos/Calculadora (3.6).

### 5.4 Fluxo e regras — `tests/Feature/PostSale/*`

- **Resultado:** dataset do status do edital para cada combinação (reaproveitar o dataset do M2 2.6: todos `won`; `won` + `lost`; `won` + `pending` antes/depois da sessão; todos `challenged`; `lost` + `disqualified` + `ineligible`; muitos itens) agora **gravando pela tela**; antes da sessão ⇒ recusado; "Aplicar a todos" (JS-less: só reexibe, não grava); `won` sem preço ⇒ erro; campos não aplicáveis zerados mesmo se enviados; total adjudicado do cliente ignorado; `pending` desinforma; sair de `won` com empenho ⇒ erro e nada gravado; linhas inalteradas não auditam; um `tenders.results_informed` por salvamento; **REV2-03 do M2**: item travado não aceita mudança de quantidade/unidade nem que seja por arredondamento ("12,5" → "12,50" é igual; "12,5" → "12,501" é erro).
- **Pós-venda bloqueado:** nenhum `won` ⇒ tela bloqueada (200) com o botão "Corrigir resultado"; com ≥ 1 `won` e itens pendentes ⇒ liberado; POST de empenho em edital bloqueado ⇒ erro.
- **Empenho:** só itens `won`; item de outro edital da mesma empresa recusado; quantidade acumulada (fixture 5.1); dois empenhos do mesmo item; número duplicado no edital e igual em outro edital; `amount` = R3 e `amount` do cliente ignorado; aviso de preço ≠ adjudicado; **travas** (compra bloqueia mudar quantidade; NF bloqueia itens/preços); exclusão do empenho; duas gravações em sequência que estourariam a soma (a segunda falha).
- **[b] Compra:** 1 por item de empenho (segunda ⇒ edita); orçamento de outro produto e orçamento aguardando ⇒ erro; prefill de orçamento (preço, prazo, frete rateado) e de simulação (última); `delivery_due_at`; exclusão.
- **[b] NF:** 1 por empenho; `invoice_items` com `amount` = R2; `tax_pct` nulo permitido ⇒ passo 3 "em andamento"; aviso de valor ≠ empenho.
- **[b] Margens:** tela com os números do PE 112 (seção 2.1, R$ 11.454,50 / −R$ 364,50 / −0,75 p.p.), "N de M itens", "—" para itens incompletos, margem negativa, mudança de tributo real recalcula sem gravar derivados.
- **Exclusão segura** (2.9) com `delete_blocked` auditado e FKs `restrict` (teste de banco).
- **Auditoria** (3.5), **CSV** (colunas por permissão, `CsvNumber` em margens negativas, neutralização de fórmula em número de empenho como `=1+1`), **responsividade** (marcação: cards/tabela presentes, sem `style=`), **`TranslationKeysTest`**, **arquitetura** (controllers sem `DB`/`Storage`), **migrations reversíveis** (`rollback --step=N`), **seed** idempotente com A e B.

---

## 6. Critérios de aceite (verificáveis)

| # | Critério | Parte | Como verificar |
|---|---|---|---|
| A1 | Suíte verde | a, b | `php artisan test` sem `skip`, `npx vitest run`, `vendor/bin/pint --test` |
| A2 | Migrations reversíveis | a, b | `migrate:fresh --seed` → `migrate:rollback --step=N` → `migrate` (SQLite; MySQL no `hostinger-dev`, **lembrar**: pendente do M4) |
| A3 | Resultado por item | a | PE 045: informar 3 `won`, 2 `lost`, 1 `disqualified` ⇒ status "Venceu 3 de 6 itens", total R$ 16.400,00, pós-venda liberado; histórico com 2 linhas; "Aplicar a todos" funciona com e sem JS |
| A4 | Total e posição decididos pelo servidor | a | POST forjado com `awarded_total` ou posição em `lost` ⇒ ignorados; `won` sem preço ⇒ erro |
| A5 | Pós-venda bloqueado | a | PE 103 mostra a tela bloqueada com os 5 itens e o botão "Corrigir resultado"; com 1 item corrigido para `won`, libera |
| A6 | Empenho | a | PE 112: empenho 2026NE000873 de R$ 48.600,00 com 2 itens; tentar empenhar 601 de 600 ⇒ erro; item perdido não aparece; vencido de outro edital recusado |
| A7 | Trava e exclusão | a | edital com empenho não exclui; item com empenho não sai de `won`; mensagens do 2.9 |
| A8 | Fixture | a, b | `post-sale-cases.json` do diretor verde em Pest (e Vitest para `awarded_total`), **sem** o dev ter acesso aos esperados antes de implementar |
| A9 | Compra e NF | b | PE 112: compras e NF do seed; tributo real em branco deixa o passo 3 "em andamento" |
| A10 | Margens | b | tela do PE 112: 32,82% bruta, 24,32% calculada, 23,57% tributada, −R$ 364,50 / −0,75 p.p.; itens incompletos mostram "—" e "N de M" |
| A11 | Margens ocultas | b | Operador: **nenhum** valor de compra, tributo ou margem em tela, CSV e HTML; Gestor vê; CSV com margem só com `financials.export` |
| A12 | Isolamento | a, b | `PostSaleIsolationTest` verde com inventário e A × A' |
| A13 | Auditoria | a, b | resultado, empenho, compra, NF, exportação e bloqueios geram linha com `company_id` certo; um `results_informed` por salvamento |
| A14 | Responsivo | a, b | QA em **390, 768 e 1440 px** contra `EditalResultado`, `EditalPosVenda`, `EditalPosVendaBloqueado` e `Resp08/09/10` (só as telas alteradas): cards no celular, stepper vertical, salvar fixo, alvos ≥ 44 px, sem rolagem horizontal, sem violação de CSP |
| A15 | Tradução e dependências | a, b | `TranslationKeysTest` verde; nenhum pacote novo; `composer audit` e `npm audit --audit-level=high` limpos |

---

## 7. Decisões deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | Dividir em M5a (resultado + empenho) e M5b (compra + NF + margem + financeiro) | ≈ 2,8 M4 não cabe em uma sessão (ADR-0015, revisão de 02/12); o M5a já entrega o desbloqueio do pós-venda. |
| D2 | Mesma aritmética e arredondamento do M4 (`Money`, meio-para-cima simétrico, uma vez por saída); percentual sobre o valor já arredondado; sem `ceilDiv` | Nenhuma regra nova a explicar; o usuário confere com os números da tela. |
| D3 | Consolidado = soma de valores **por item já arredondados**; percentual sobre a venda dos itens que entram na métrica; "N de M itens" | A tabela fecha na tela (2 346 + 1 785 = 4 131) e itens incompletos não distorcem a % . |
| D4 | Valores derivados (margens, produto comprado, total do item) **não são gravados**; só entradas e os totais que a SPEC pede (`amount`, `awarded_total`, `delivery_due_at`) | Zero risco de dado velho; uma fonte (`MarginCalculator`). Desvio da SPEC 4: sem `purchases.margin`, `product_amount`, `invoices.tax_*`, `taxed_margin` (P11). |
| D5 | Compra 1:1 com item de empenho; quantidade comprada = empenhada; custo unitário como entrada | Casa com o protótipo ("600 × R$ 29,50") e com o ADR-0010; compra parcial fica fora. |
| D6 | NF 1:1 com empenho; tributo real por item, nulável; sem rascunho | Protótipo mostra tributo por item; nulo faz o papel do rascunho e permite o Operador registrar a NF. |
| D7 | Tributo estimado **gravado na compra**, pré-preenchido pela última simulação do item | Resolve o "qual simulação vale" deixado pelo M4 sem FK nova; histórico não muda quando a simulação muda. |
| D8 | Compras exigem `financials.view`; NF não exige; margens e valores de compra fora de telas/CSV sem Margens | ADR-0012 (valores de compra ocultos em toda parte) sem criar campos "só escrita". |
| D9 | Rotas aninhadas por edital com `scopeBindings`; compra e NF sem UUID próprio na URL | SEC1-07; menos parâmetros resolvidos = menos superfície. |
| D10 | Um evento de auditoria `tenders.results_informed` por salvamento (eventos de model mudos) | Evita uma linha por item por clique; guarda o antes/depois. |
| D11 | Resultado só depois da sessão; correção livre exceto sair de `won` com empenho | Mantém o pós-venda consistente sem travar correções de digitação. |
| D12 | Resultado em **página** em vez de modal | Funciona sem JS, no celular vira tela cheia como o `Resp08` pede, e reaproveita o botão `tenders.results.edit` do M2. |

---

## 8. Perguntas para o diretor de TI

| # | Pergunta | Padrão recomendado se não houver resposta |
|---|---|---|
| P1 | Aprovar a divisão em **M5a** (resultado + empenho) e **M5b** (compra + NF + margem + financeiro)? | Sim; aprovar só o M5a agora e estimar o M5b depois do aceite. |
| P2 | Permitir informar resultado **antes** da sessão do edital? | Não: bloquear até `session_at` (ADR-0004 trata o resultado como pós-sessão). |
| P3 | Regras do resultado: `won` exige valor unitário e posição vazia vira 1; `lost` aceita posição; demais sem posição/valor; corrigir é livre, **exceto** sair de `won` quando há empenho; "Aplicar a todos → Venceu" exige o preço item a item? | Sim a tudo, como em 2.6. |
| P4 | Valor do empenho: **calculado** pelo servidor (soma dos itens) e preço unitário do empenho **pré-preenchido** com o adjudicado, editável com aviso se diferir? | Sim (R3; aviso não bloqueia). |
| P5 | Vários empenhos por edital (inclusive o mesmo item em dois empenhos, somando ≤ vencida) e número de empenho único **por edital**? | Sim a tudo. |
| P6 | Compra 1:1 com item de empenho, quantidade comprada = quantidade empenhada, entrada pelo **valor unitário**, prazo em **dias** (data prevista calculada)? | Sim. Compra parcial ou em várias remessas fica para depois. |
| P7 | "Margens e valores financeiros": ocultar valor unitário/frete/custo da compra, tributo estimado e real, todas as margens e o consolidado; **criar/editar/excluir compra exige Margens Ver**; NF sem Margens registra sem tributo; valores de **venda** (adjudicado, empenho, NF) ficam com Resultado e pós-venda? | Sim, como em 3.6. Alternativa estrita: tratar também o valor da venda como financeiro (esconde o empenho). |
| P8 | Tributo estimado da "margem calculada": pré-preencher com a **simulação mais recente do item** (se o usuário vê Calculadora), editável, gravado na compra? | Sim. Sem simulação e sem digitação, a margem calculada fica "—". |
| P9 | Definição das margens (bruta = venda − produto − frete; calculada = bruta − tributo estimado; tributada = bruta − tributo real; todas em % **sobre a venda**, 2 casas, meio-para-cima; consolidado por soma dos itens; "N de M itens")? Confere com o protótipo? | Sim (2.1; o protótipo mostra 1 casa e o M4 já fixou 2). |
| P10 | NF: **uma por empenho**, valor da NF digitado (aviso se ≠ empenho), tributo real **por item** e opcional, **sem rascunho**? | Sim. Faturamento parcial/várias NF fica para depois. |
| P11 | Atualizar a SPEC 4: sem `purchases.margin` e `product_amount` (entram `unit_cost`, `delivery_days`, `estimated_tax_pct`); sem `invoices.tax_estimated/tax_actual/taxed_margin` (entra `invoice_items`); `commitment_notes.amount` calculado; `commitment_notes.created_by/updated_by`? | Sim, o diretor atualiza a SPEC 4 ao aceitar. |
| P12 | Travas: item de empenho com compra não muda quantidade; empenho com NF não muda itens/preços; empenho só exclui sem compras e sem NF; compra e NF excluem livremente? | Sim. |
| P13 | Anexos (PDF do empenho, XML/PDF da NF) ficam **fora** do M5 e vão para o backlog? | Sim (reduz upload, cota e download; o campo do protótipo vira backlog). |
| P14 | CSV: só no M5b, uma linha por item de empenho, colunas financeiras só com `financials.export`; no M5a, nenhuma exportação nova? | Sim. |
| P15 | "Histórico do resultado" da aba Resultado montado a partir de `audit_logs` (e primeira prioridade de corte se o M5a apertar)? | Sim; se cortar, a aba mostra só o resumo por item. |
| P16 | Aceitar **página** no lugar do modal do protótipo para "Informar resultado"? | Sim (D12). |
| P17 | Nome do fornecedor e código do orçamento dentro do pós-venda dependem do **Ver** de Fornecedores/Orçamentos (padrão SEC1-01), e a compra exige ver Fornecedores para ser criada? | Sim. |

---

## 9. Tarefas para o Ollama (`qwen2.5-coder:7b`)

Regra do `CLAUDE.md`: só tarefas **mecânicas, autocontidas e bem especificadas**; saída é rascunho de júnior, sempre revisada, com Pint e testes; registrar em `docs/ollama-uso.md`. **Aviso do registro:** nas tentativas de 02/12 o Ollama falhou ou entregou rascunho fraco (Pest escrito como PHPUnit, acentos ignorados). Verificar `status.json` antes; se estiver fora, o dev faz.

**Pode ir (cada item com o texto da tabela deste plano colado no pedido):**

| Id sugerido | Tarefa | Entrada | Revisão obrigatória |
|---|---|---|---|
| `ehda-m5-mig-commitment-notes-01` | Migration `commitment_notes` | tabela 2.3 | FKs `restrict`/`cascade`, índices, `down` |
| `ehda-m5-mig-commitment-items-02` | Migration `commitment_note_items` | tabela 2.3 | idem |
| `ehda-m5-mig-purchases-03` [b] | Migration `purchases` | tabela 2.4 | idem |
| `ehda-m5-mig-invoices-04` [b] | Migrations `invoices` e `invoice_items` | tabela 2.4 | idem |
| `ehda-m5-lang-post-sale-05` | Esqueleto de `lang/pt_BR/post_sale.php` com **as chaves que o dev listar** (rótulos de colunas, abas, estados do stepper, mensagens de bloqueio, cabeçalhos do CSV) e **o texto em pt-BR fornecido por mim**; mesma estrutura de `price_simulations.php` | lista de chaves + textos | acentos, plural (`trans_choice`), chaves usadas × existentes (`TranslationKeysTest`) |
| `ehda-m5-factories-06` | Factories de coluna simples (`CommitmentNoteFactory`, `CommitmentNoteItemFactory`, `PurchaseFactory`, `InvoiceFactory`) **só com os atributos e a empresa herdada do pai**, no molde da `TenderItemFactory` | colunas 2.3/2.4 + o molde | valores derivados nunca à mão (2.10); `company_id` do pai |
| `ehda-m5-fixture-inputs-07` | **Entradas** (sem esperado) de ~25 casos aleatórios para a fixture: valor unitário, quantidade com até 3 casas, custo, frete, % estimado e real, dentro dos limites de 2.1, como JSON no formato do `price-calculator-cases.json` | limites e formato | o diretor confere faixas e calcula os **esperados de forma independente** |
| `ehda-m5-csv-header-08` [b] | Mapeamento chave → coluna do cabeçalho do CSV em `lang` (3.7) | lista | ordem e acentos |
| `ehda-m5-enum-labels-09` | Rótulos pt-BR de `PostSaleStep`/`StepState` | lista | — |

**NÃO vai para o Ollama:** `MarginCalculator`, `AwardedTotal`, `CommitmentArithmetic` e qualquer fórmula de 2.1; valores **esperados** da fixture; `PostSaleVisibility`, policies, `ForgetsInput`, Form Requests (regras de validação de dinheiro e de escopo por empresa), serviços e `lockForUpdate`; rotas e `scopeBindings`; auditoria; testes de isolamento, permissões e de dinheiro (o Pest dele saiu como PHPUnit); seeders com regra de negócio; Blade/Alpine de telas; qualquer dado de cliente, segredo ou `.env`.

---

## Respostas do diretor de TI (02/12/2026)

Decisões de negócio confirmadas por Jef (P1, P2, P5, P13); as demais, pelo diretor.

- **P1 — Divisão:** aprovada. **Só o M5a** agora (itens marcados [a]); o M5b terá nova estimativa e aprovação depois do aceite do M5a. As perguntas só do M5b (P6–P10, P14) ficam abertas até lá.
- **P2 — Resultado antes da sessão:** **não** (Jef). Bloqueado até `session_at`.
- **P3 — Regras do resultado:** sim, como em 2.6.
- **P4 — Valor do empenho:** calculado pelo servidor; preço unitário pré-preenchido com o adjudicado, editável com aviso que não bloqueia.
- **P5 — Vários empenhos e parciais:** **sim** (Jef); número único por edital.
- **P11 — SPEC 4:** sim; o diretor atualiza a SPEC no aceite (no M5a, só `commitment_notes` e `commitment_note_items`).
- **P12 — Travas:** sim (no M5a valem as do empenho; as de compra/NF entram no M5b).
- **P13 — Anexos:** **fora do M5** (Jef); vão para o backlog.
- **P15 — Histórico do resultado via `audit_logs`:** sim, e é o primeiro corte se apertar.
- **P16 — Página no lugar do modal:** sim.
- **P17 — Ver de Fornecedores/Orçamentos dentro do pós-venda:** sim (o que se aplicar no M5a).
- **Fixture do M5a:** grupos `awarded_total` e `commitment_quantity` gerados pelo diretor em `tests/Fixtures/post-sale-cases.json`; os grupos de margem e `progress` entram no M5b.


---

## Implementação do M5a (02/12/2026)

Escopo: só os itens [a]. Compra, NF, margem, `PostSaleProgress`, `PostSaleVisibility`, CSV do pós-venda e anexos (P13) **não** foram feitos.

**Entregue**
- Cálculo puro: `App\Support\PostSale\AwardedTotal` (R1/R2) e `CommitmentArithmetic` (R3/R13), com `PostSaleException` (`invalid_input`, `out_of_range`, `zero_value`, `exceeds_awarded`; uma classe só em vez de `PostSaleOutOfRange`). Fixture do diretor consumida em Pest (`PostSaleFixtureTest`, grupos `awarded_total` e `commitment_quantity`) e em Vitest (`tests/js/postSale.test.js`, `awardedTotal` em `pricing.js`).
- Models `CommitmentNote` (auditado, `GuardsDeletion`) e `CommitmentNoteItem`; `Tender::commitmentNotes/commitmentNoteItems/hasWonItems`, `deletionBlockers()` com a nota de empenho; `TenderItem::isWon/wonQuantityMilli/empenhadoMilli`; remoção de item com empenho recusada com mensagem própria. Migrations e factories do diretor reaproveitadas sem alteração.
- Serviços `TenderResultService` (sessão passada, `lockForUpdate`, campos não aplicáveis zerados, trava de sair de `won` com empenho, um `tenders.results_informed` por salvamento, `TenderStatusUpdater`) e `CommitmentNoteService` (R2/R3/R13 sob trava, aviso de preço diferente, número único por edital, `commitment_notes.items_synced`).
- Rotas `routes/post-sale.php` (9, `scopeBindings`), controllers finos, Form Requests, `TenderPolicy` (`viewResult`, `viewPostSale`, `updateResult`; auxiliar `permissionIn`) e `CommitmentNotePolicy`. Abas Resultado e Pós-venda e botão "Informar resultado" só com rota e permissão.
- Telas: resultado (página, não modal), aba Resultado com histórico (de `audit_logs`, P15, mantido), pós-venda bloqueado e passo "Nota de empenho", formulário de empenho. Alpine CSP: `resultForm` e `commitmentItems`. "Aplicar a todos" funciona sem JS (reexibe sem gravar).
- Textos em `lang/pt_BR/post_sale.php` e `tenders.php` (abas); aviso `warning` no componente `flash`.

**Decisões**
- Passos 2–4 do pós-venda (compra, NF, margem) e o stepper foram **omitidos** (opção mais simples); entram no M5b.
- Seed: `PostSaleSeeder`. O PE 112 do `TendersSeeder` foi **alterado** para o do protótipo (Luva 600, Álcool 1.200 vencidos; 3º perdeu); empenho 2026NE000873 = R$ 48.600,00; preços adjudicados em todos os itens vencidos; empresa B ganhou o PE 188/2026 (1 item vencido e 1 empenho). `DatabaseSeederTest` ajustado (B passa a ter 1 edital `won`).
- Inventários antigos ajustados porque as rotas `tenders.*` cresceram: `RouteArchitectureTest` (15 → 24), `TendersIsolationTest` (exclui as rotas do M5a, que têm inventário próprio) e a varredura `M01IsolationQaTest` (inclui `commitmentNote`).
- Sem coluna nem tabela novas além das duas migrations do diretor.

**Verificação:** `php artisan test` (1224 verdes), `npx vitest run`, `pint --test`, `npm run build`, `migrate:fresh --seed`, rollback `--step=2` + `migrate` OK. QA visual em 390 e 1440 px (resultado e pós-venda) sem rolagem horizontal nem erro de console; pendente: MySQL no `hostinger-dev` (como no M4).

### Correções da revisão (M5a)

- REV5-01: `App\Support\OldInput::scalars` sanitiza valores forjados (arrays) antes de `old()` nos formulários de nota e de resultado e em `applyToAll`; regras `string` nos campos de itens no modo aplicar a todos.
- REV5-02: as cinco rotas de nota de empenho exigem `viewPostSale` antes do Form Request (403, não 422).
- REV5-03: consultas agrupadas (`CommitmentNoteItem::quantitiesByItem`) eliminam o N+1 no formulário e na validação de quantidade.
- REV5-04: `result_informed_at/by` só mudam quando o resultado muda; alterar o preço adjudicado de item ganho com empenho é permitido, com aviso não bloqueante na tela de resultados.
- REV5-05: `lockForUpdate` nos itens ao sincronizar a licitação e na nota recarregada ao salvar (nota removida em paralelo gera erro de validação). REV5-06 segue no backlog.

## Aceite do M5a (02/12/2026)

**M5a aceito pelo diretor de TI.** Revisão: aprovado com correções (0 alta, 1 média, 5 baixas), REV5-01..05 corrigidas (ver `M05a-revisao.md`). SPEC 4 atualizada para `commitment_notes`/`commitment_note_items`. Pendentes fora do ambiente: migrations e concorrência no MySQL. O M5b (compra, NF, margens) aguarda estimativa e aprovação de Jef.

## Escopo do M5b ajustado por Jef (02/12/2026)

Pausados (backlog, retomáveis sem retrabalho): **nota fiscal** (`invoices`/`invoice_items`) e, com ela, a **margem tributada** e o Δ estimado × real (R9, R11 real, R12); **exportação CSV** do pós-venda (3.7, P14). Também pausados no M6: alertas por **e-mail** (os alertas dentro do sistema continuam). O M5b fica: compra por item, margem bruta e calculada (R4–R8), consolidado do edital (R10 para A e B), visibilidade financeira e estado dos passos sem a NF. CSVs já existentes (M1–M4) não mudam.

## Respostas do diretor de TI para o M5b (02/12/2026)

Escopo reduzido por Jef (seção anterior): **sem NF, sem margem tributada, sem CSV**. Jef aprovou M5b → M6 → M7.

- **P6 — Compra:** sim. 1:1 com item de empenho, quantidade = empenhada, valor unitário, prazo em dias. Compra parcial ou várias remessas: backlog.
- **P7 — Visibilidade (Jef):** sim, **compra só com "Ver" em Margens** (Gestor/Admin). **Acréscimo de Jef:** quem não tem esse acesso vê, no lugar da ação de registrar compra, um **aviso explicando que a atividade exige acesso a "Margens e valores financeiros"** (pedir ao Admin da empresa), em vez de o passo sumir sem explicação. Valores de venda (adjudicado, empenho) continuam com Resultado e pós-venda.
- **P8 — Tributo estimado:** sim (simulação mais recente do item, se vê Calculadora; editável; gravado na compra).
- **P9 — Margens:** sim, 2 casas. Só bruta e calculada (a tributada volta com a NF).
- **P10, P14:** pausados com a NF e o CSV.
- **Passos da aba Pós-venda (stepper):** Empenho → Compra → Margem; o passo da NF aparece como **"Nota fiscal — em breve"** desabilitado, para o cliente saber que vem depois.
- **Fixture:** grupos `item_margin` (19 casos) e `consolidated_margin` (6 casos) em `tests/Fixtures/post-sale-cases.json`, gerados pelo diretor (PE 112: bruta 32,82%, calculada 24,32%, tributo efetivo 8,50%).

---

## Implementação do M5b (02/12/2026)

Escopo: o reduzido por Jef (compra, margem bruta e calculada, consolidado, visibilidade, stepper). **Não** feitos: nota fiscal, margem tributada (R9, R11 real, R12) e CSV.

**Entregue**
- Cálculo puro: `MarginCalculator` (`item` R4–R8; `consolidate` R10/R11 para os conjuntos A e B), com `ItemMarginInput`, `ItemMargin` e `ConsolidatedMargin`. Fixture do diretor (`item_margin`, 19 casos; `consolidated_margin`, 6) consumida em `PostSaleFixtureTest`; sem alteração de arredondamento (só `Money`).
- `Purchase` (`Auditable`, `BelongsToCompany`, `HasPublicUuid`; migration do diretor sem alteração) e `PurchaseFactory`; `CommitmentNoteItem::purchase()`. `PurchaseService` (transação, `lockForUpdate` no item de empenho, segunda gravação edita; fornecedor/orçamento por UUID no escopo da empresa; orçamento respondido e do mesmo produto; `delivery_due_at` calculado; estouro vira erro de validação) com `draft()`: prefill do orçamento (custo, prazo, frete rateado `roundDiv(frete × q_empenho, q_referência)`) e do tributo da simulação mais recente (só com Ver em Calculadora).
- `PostSaleVisibility::for(User)`, `PurchasePolicy` (ação em pós-venda + `financials.view`; criar também exige Ver em Fornecedores), `PurchaseRequest`, `PurchaseController` e 5 rotas `tenders.purchases.*` (sem UUID próprio: via `{commitmentNoteItem}`, `scopeBindings`). Tela de compra com escolha de orçamento por GET (sem JS).
- `PostSaleProgress` + enums `PostSaleStep`/`StepState` e componente `post-sale.stepper` (Empenho → Compra → "Nota fiscal — em breve" desabilitado → Margem; Margem só com Margens). Seções "2. Compra" e "3. Margem" (por item e consolidada, "N de M itens", "—" para itens incompletos).
- Sem Margens: nenhum valor de compra, tributo ou margem é lido nem renderizado; no lugar da ação há aviso "exige acesso a Margens e valores financeiros — peça ao Admin". Não há endpoint JSON novo.
- Travas: item de empenho com compra não sai do empenho; empenho com compra não é excluído; fornecedor e orçamento usados em compra não são excluídos ("Usado em N compras."); excluir a compra é sempre permitido (com permissão) e auditado (`purchases.{created,updated,deleted}`).
- Seed: compras do PE 112 (Luva 29,50 + 850,00, 10 dias; Álcool 11,25 + 600,00, 7 dias; tributo 8,5%): consolidado R$ 15.950,00 · 32,82% bruta e R$ 11.819,00 · 24,32% calculada.

**Decisões / desvios**
- Orçamento escolhido na tela recarrega a página por GET (`?quote=`), sem Alpine novo.
- `RouteArchitectureTest` (24 → 29 rotas), `TendersIsolationTest` e `M01IsolationQaTest` (item de empenho na varredura) ajustados; a exclusão da compra fica fora da varredura de `GuardsDeletion` (sem dependentes).
- Testes: `PurchaseTest`, `PurchaseIsolationTest` (A×B e A×A'), seed e fixtures.

### Correções da revisão (M5b)

- REV6-01: o rateio do frete protege a multiplicação contra estouro; sem rateio possível o frete fica vazio com aviso (nunca `0,00` silencioso e nunca 500); na gravação o estouro de R4–R8 é erro de validação.
- REV6-02: sem Ver em Fornecedores o nome do fornecedor não é carregado nem impresso no formulário (seletor e frase do orçamento).
- REV6-03: `PurchaseRequest::authorize()` checa a ação (Margens + Criar/Editar) antes de validar: 403, não 302.
- REV6-04: "Registrar compra" só com Fornecedores; sem ele aparece "Requer acesso a Fornecedores". Editar e excluir passaram a seguir a ação própria (Editar/Excluir) em vez de Criar.
- REV6-05 (decisão do diretor): com orçamento escolhido, o fornecedor da compra deve ser o do orçamento ("O fornecedor da compra deve ser o do orçamento escolhido.").
- REV6-06: testes acrescentados (estouro, fornecedor oculto, PUT sem permissão, fornecedor × orçamento, arrays forjados). Backlog: `purchases.*` em `audit_logs` grava custo, frete e tributo; a futura tela de auditoria/histórico deve filtrá-los por "Margens" (anotar no M6). Rever a exceção de `purchases.destroy` no `RouteArchitectureTest` quando a NF chegar.

## Aceite do M5b (02/12/2026)

**M5b aceito pelo diretor de TI** no escopo reduzido (sem NF, margem tributada e CSV). Revisão: aprovado com correções (0 alta, 2 médias, 4 baixas), todas corrigidas (ver `M05b-revisao.md`). SPEC 4 atualizada (`purchases`; `invoices` marcada como pausada).
