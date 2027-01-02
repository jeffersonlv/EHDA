# M03 — Orçamentos

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. Orçamentos, devolutiva e comparativo estão no código (`QuoteRequestService`, `QuoteAnswerService`, `QuoteComparison`). Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015) · **Data:** 2026-11-28 · **Situação:** plano para revisão do diretor de TI (perguntas na seção 8)
- **Linha do roadmap (SPEC 8):** solicitar, devolutiva com PDF, comparativo por produto.
- **Base:** M0 aceito; M1 implementado e **recebendo as correções do QA/segurança** (limitadores nomeados `exports`/`downloads`/`document-uploads`, cota por empresa em `DocumentStorage::ensureQuota`, regra "Negar Ver" em colunas de outro módulo — SEC1-01/02, QA1-01/02); M2 em desenvolvimento no worktree `ehda-m2` (branch `m2-editais`). Este plano **usa** os nomes do código real: `Product`, `Supplier` (`active`), `SupplierContact` (`is_primary`), `SupplierService::syncContacts`, `Tender`, `TenderItem` (`number`, `unit`, `quantity`, `isLocked()`), `TenderService::syncItems`, `DocumentStorage`, `PdfFile`, `DeletionGuard`/`GuardsDeletion`, `Auditable`, `CsvExporter`, `Search::like`, `CompanyClock`, `NavigationBadges`, `PermissionResolver`, `CompanyScopedPolicy`, `Module::Quotes` (já existe) e o item de menu `quotes.index` (já está em `config/ehda.php`, sem badge). Se algum nome mudar no merge do M1/M2, vale o implementado.
- **Pré-requisito:** M2 aceito e mesclado (o M3 cria FK para `tender_items`). O M2 ainda usa `throttle:10,1`/`throttle:60,1`/`throttle:30,1`; ao rebasear sobre a correção do M1, passa para os limitadores nomeados — o M3 já nasce com eles.
- **Este plano não contém código de produção.** Código em inglês; textos em pt_BR via `lang/pt_BR/quotes.php`.
- **Tamanho:** uma sessão de dev. Prioridade e corte na seção 1.4.

---

## 1. Escopo e ADRs

### 1.1 Dentro do M3

1. **Solicitar orçamento** (`quotes`, ADR-0008): produto/serviço, quantidade de referência (+ unidade), item de edital relacionado (opcional), condições pedidas (opcionais: preço-alvo unitário, prazo desejado, frete esperado), data da solicitação; **vários fornecedores → um orçamento por fornecedor**, todos na mesma transação; para cada fornecedor, **escolha do contato** (padrão: o principal).
2. **Envio ao fornecedor = registro interno.** Sem e-mail automático (ADR-0014: SMTP só para o próprio sistema; o protótipo não tem envio). Proposta P3: link `mailto:` opcional no detalhe do orçamento aguardando (abre o cliente de e-mail do usuário; o servidor não envia nada).
3. **Registrar devolutiva**: preço unitário, prazo (dias), frete, tributo destacado (%), data da resposta, validade da proposta (opcional), **PDF** (proposta/ficha técnica) pelo mesmo `DocumentStorage` + `PdfFile` + **cota da empresa** do M1; status `awaiting` → `answered`. Editar a devolutiva depois (corrigir digitação), trocar ou remover o PDF.
4. **Lista** com abas/contadores (Todos, Aguardando feedback, Respondido), busca, filtros (status, produto, fornecedor, edital, período), paginação, contador no menu (aguardando), exportação CSV.
5. **Comparativo por produto**: orçamentos do produto lado a lado, custo total, destaques **menor preço**, **menor custo total**, **menor prazo**, cartões de resumo, atalhos **"Simular"** (M4, só quando a rota existir) e **"Registrar devolutiva"**; exportação CSV do comparativo.
6. **Tempo de resposta do fornecedor**: dias entre solicitação e resposta (gravado), "aguardando há N dias", média por fornecedor.
7. Permissões do módulo **Orçamentos** (5 ações) e a regra **"Negar Ver" de outros módulos** (Fornecedores, Produtos, Editais, Margens) nas telas e nos CSV (seção 3.6).
8. Auditoria, exclusão segura e os **bloqueios em M1/M2** (fornecedor, contato, produto, item de edital, edital — tabela 2.7).
9. Pendências que o M1/M2 deixaram para o M3: colunas "Orçamentos resp./solic." e botão "Orçamento" (Fornecedores), "Solicitar orçamento", "Último orçamento" e "Orçamentos recentes" (FornecedorDetalhe), coluna "Orçamentos" + "Comparar/Solicitar" nos itens e resumo "Orçamentos" (EditalDetalhe).

### 1.2 Fora do M3

| Item | Módulo |
|---|---|
| Calculadora, "Partir de um orçamento", simulações salvas; bloqueio de exclusão de orçamento usado em simulação | M4 (o M3 só gera o link `calculator.create?quote={uuid}` quando a rota existir — padrão `Route::has` do D9 do M0) |
| Compra a partir de orçamento (`purchases.quote_id`); bloqueio por compra | M5 |
| Cartão "Orçamentos aguardando" e "2 há mais de 5 dias" no dashboard; lembrete por e-mail | M6. _Atualizado em 02/01/2027:_ o cartão existe no painel (`DashboardData::quotes`). O lembrete por e-mail de orçamentos não aparece no resumo diário (`DigestBuilder` não cita orçamentos): continua pendente e não foi confirmado no código. |
| Envio automático do pedido por e-mail, portal do fornecedor, link público para o fornecedor responder | Fora do MVP (P3) |
| Vários PDFs por orçamento; histórico de várias devolutivas por pedido | Fora do MVP (ADR-0008 rejeitou tabelas separadas; P6) |
| Status "cancelado/sem resposta" | Fora do MVP (ADR-0008 tem dois status; P7) |

### 1.3 ADRs

| ADR | Status | Uso no M3 |
|---|---|---|
| 0003 Isolamento | Aceita | `BelongsToCompany` + `HasPublicUuid` em `Quote`; 404 entre empresas; todo UUID do corpo resolvido no escopo da empresa (produto, fornecedor, contato **do fornecedor**, item de edital); PDF em `companies/{uuid}/quotes/`; teste A × B em toda rota. |
| 0007 Calculadora | Aceita | Só o atalho "Simular" (orçamento respondido → M4). Nenhum cálculo de margem no M3. |
| 0008 Orçamento em tabela única | Aceita | Tabela única `quotes`, data de solicitação e de resposta, status `awaiting`/`answered`, um orçamento por fornecedor, tempo de resposta, comparativo dos respondidos. |
| 0009 Responsivo | Aceita | Seção 4 (`Resp15–18`). |
| 0012 Permissões | Aceita | `Module::Quotes` (view/create/update/delete/export) + "Ver" dos módulos cruzados (seção 3.6). |
| 0013 Suposições de UX | Aceita | Contatos com telefone/celular/e-mail (exibição do contato escolhido); "preço" = custo do fornecedor (é o valor que vai para a calculadora). |
| 0014 Hostinger | Aceita | Sem e-mail automático; PDF no storage privado com cota; CSV em stream; consultas paginadas. |
| 0002, 0005, 0006, 0010, 0015 | Aceitas | Stack; contatos 1:N; PDF no mesmo padrão de upload; item de edital; processo. |

**Nenhum ADR em "Proposta" é usado. Nada bloqueado.**

### 1.4 Ordem de trabalho (e corte)

1. Migration, enum, model `Quote`, `QuoteNumberer`, `Money`, factories + unitários.
2. Solicitar (N orçamentos) + isolamento + permissões.
3. Devolutiva com PDF + cota + download.
4. Lista com abas, filtros, contador no menu, CSV.
5. Comparativo (regras da seção 2.5) + testes de empate/nulos.
6. Bloqueios de exclusão em M1/M2 (tabela 2.7) — **obrigatório**, não corta.
7. **Se faltar tempo** (vai para o início do M4, sem afetar o aceite do núcleo): CSV do comparativo; colunas/blocos de orçamento em Fornecedores, FornecedorDetalhe e EditalDetalhe (item 9 de 1.1); link `mailto:`.

---

## 2. Banco de dados, models e regras

Convenções do M0–M2: `id` interno, `uuid` v4 (`HasPublicUuid`), `company_id` via `BelongsToCompany` (fora do `$fillable`), migrations novas e reversíveis, prefixo `2026_11_30_0000NN_`. Valores em `decimal(14,2)`, percentuais em `decimal(5,2)`, quantidades em `decimal(14,3)` (igual a `tender_items.quantity`).

### 2.1 `quotes` — `..._000001_create_quotes_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid` | | |
| `company_id` | foreignId → `companies` `cascadeOnDelete` | |
| `number` | unsignedInteger | sequencial **por empresa**, exibido "ORC-0241" (`str_pad` 4, cresce sem limite); fora do `$fillable` (P5) |
| `product_id` | foreignId → `products` **`restrictOnDelete`** | backstop do bloqueio de exclusão de produto |
| `supplier_id` | foreignId → `suppliers` **`restrictOnDelete`** | backstop (P5 do M1: qualquer orçamento bloqueia) |
| `contact_id` | foreignId → `supplier_contacts` **`restrictOnDelete`** | contato escolhido; **do mesmo fornecedor** (garantido na escrita) |
| `tender_item_id` | foreignId nullable → `tender_items` **`restrictOnDelete`** | "Edital relacionado" = item do edital (o protótipo mostra "PE 045/2026 · item 1"); mesmo produto do orçamento (P4) |
| `requested_by` | foreignId nullable → `users` `nullOnDelete` | |
| `requested_at` | date | data local da empresa (não é instante) |
| `reference_quantity` | decimal(14,3) | > 0 |
| `unit` | string(30) | cópia da unidade do item do edital, senão do produto, senão digitada |
| `target_price` | decimal(14,2) nullable | preço-alvo unitário |
| `target_lead_time_days` | unsignedSmallInteger nullable | prazo desejado |
| `target_freight` | decimal(14,2) nullable | frete esperado (total) |
| `status` | string(20) default `awaiting` | enum `QuoteStatus`; **só o serviço grava** (fora do `$fillable`) |
| `price` | decimal(14,2) nullable | preço unitário respondido |
| `lead_time_days` | unsignedSmallInteger nullable | prazo de entrega |
| `freight` | decimal(14,2) nullable | frete **total** para a quantidade de referência do pedido; 0 = "Incluso (CIF)"; nulo = "Não informado" |
| `tax_pct` | decimal(5,2) nullable | tributo destacado pelo fornecedor (informativo; a SPEC chama `tax` — P5) |
| `answered_at` | date nullable | data local |
| `valid_until` | date nullable | validade da proposta |
| `response_days` | unsignedSmallInteger nullable | `answered_at − requested_at` em dias, gravado pelo serviço (consulta portátil SQLite/MySQL, média por fornecedor sem `DATEDIFF`) |
| `answered_by` | foreignId nullable → `users` `nullOnDelete` | |
| `datasheet_path` | string(255) nullable | `companies/{company_uuid}/quotes/{uuid4}.pdf`; fora do `$fillable` |
| `datasheet_original_name` | string(190) nullable | saneado (`DocumentStorage::sanitizeName`) |
| `datasheet_size` | unsignedInteger nullable | bytes — entra na cota |
| timestamps | | |

Índices: `unique(company_id, number)`, `index(company_id, status, requested_at)` (lista, abas, badge), `index(company_id, product_id, status)` (comparativo), `index(company_id, supplier_id, status)` (fornecedor, média), `index(tender_item_id)`.

Campos fora do `$fillable`: `company_id`, `number`, `product_id`, `supplier_id`, `contact_id`, `tender_item_id`, `requested_by`, `status`, `answered_*`, `response_days`, `datasheet_*`. O serviço grava tudo a partir de dados validados e resolvidos no escopo.

### 2.2 Enum e model

- `App\Enums\QuoteStatus`: `awaiting` ("Aguardando feedback", tom `warning`), `answered` ("Respondido", tom `success`). `label()`, `tone()` (nunca `brand`, D10 do M0).
- `App\Models\Quote` — `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion`:
  - relações `product()`, `supplier()`, `contact()` (`SupplierContact`, `contact_id`), `tenderItem()`, `requester()`, `answerer()`;
  - casts: `status` → enum, `requested_at`/`answered_at`/`valid_until` → `immutable_date`, `reference_quantity` decimal:3, `price`/`freight`/`target_*` decimal:2, `tax_pct` decimal:2;
  - `code(): string` ("ORC-0241"); `isAnswered()`; `hasAttachment()`;
  - `waitingDays(Company): ?int` = `company->today() − requested_at` (só `awaiting`);
  - `totalCostCents(string $quantity): ?int` (seção 2.5);
  - escopos `scopeFilter(array, Company, PermissionContext)` (seção 3.2), `scopeListOrder()` (aguardando primeiro; depois `requested_at desc, number desc`);
  - `deletionBlockers()`: vazio no M3; M4/M5 acrescentam "usado em N simulações"/"tem compra".
- Acréscimos nos models existentes:
  - `Product::quotes(): HasMany`; `deletionBlockers()` ganha "Tem N orçamentos.";
  - `Supplier::quotes(): HasMany`; `deletionBlockers()` (hoje `[]`) passa a "Tem N orçamentos. Desative o fornecedor em vez de excluir.";
  - `SupplierContact::quotes(): HasMany`;
  - `TenderItem::quotes(): HasMany`; `Tender::deletionBlockers()` ganha "N itens têm orçamentos vinculados." (P4).

### 2.3 Serviços (controllers não usam `DB` nem `Storage` — testes de arquitetura)

- `App\Support\Money` — aritmética **em centavos inteiros**, sem `float` e sem pacote novo (bcmath não está garantido): `toCents(string $decimal): int`, `fromCents(int): string`, `multiply(int $cents, string $quantity3): ?int` (quantidade em milésimos, arredondamento meio-para-cima; devolve `null` em estouro de inteiro — o PHP vira `float` — e a tela mostra "—"), `format(int): string` ("R$ 4.800,00"), `parse(string): string` (aceita "11,80", "1.234,56", "11.8"). Reaproveita a normalização de vírgula do M2 (`prepareForValidation`) — extrair para cá se estiver duplicada.
- `App\Services\Quotes\QuoteNumberer::next(Company): int` — dentro da transação: `Company::whereKey()->lockForUpdate()` (serializa por empresa, funciona em SQLite e MySQL) e `max(number) + 1` com `forCompany()`. `unique(company_id, number)` é a rede de segurança.
- `App\Services\Quotes\QuoteRequestService::request(array $data, User): Collection<Quote>`
  - transação única: resolve **produto** por UUID na empresa; **item de edital** (se veio e o usuário tem `tenders.view` — senão ignorado) por UUID na empresa com `product_id` igual ao do produto (≠ ⇒ `ValidationException` "O item do edital é de outro produto."); **fornecedores** por UUID na empresa, `active = true` (inativo ⇒ erro "Fornecedor inativo"); **contato** de cada fornecedor por UUID com `supplier_id` = aquele fornecedor (de outro fornecedor, mesmo da mesma empresa ⇒ erro); contagem resolvida ≠ enviada ⇒ erro;
  - `unit` = informada, senão do item, senão do produto; nenhuma ⇒ erro "Informe a unidade.";
  - cria um `Quote` por fornecedor com números consecutivos (`QuoteNumberer`), `status = awaiting`, `requested_by`;
  - **não** cria vínculo `product_supplier` quando o fornecedor é "de outro segmento" (D6);
  - devolve os orçamentos criados (flash "2 solicitações criadas: ORC-0242, ORC-0243").
- `App\Services\Quotes\QuoteAnswerService::answer(Quote, array $data, ?UploadedFile, bool $removeAttachment, User): void`
  - **quota antes de gravar** (`DocumentStorage::ensureQuota($company, $size, $freed = tamanho do PDF atual se for trocado)`), grava o PDF novo (`DocumentStorage::store($file, $company, 'quotes')`) **fora** da transação;
  - transação: `lockForUpdate` no orçamento; grava `price`, `lead_time_days`, `freight`, `tax_pct`, `answered_at`, `valid_until`, `response_days`, `answered_by`, `status = answered`, `datasheet_*`; arquivo antigo (troca ou remoção) apagado com `DB::afterCommit`; se a transação falhar, apaga o novo (mesmo padrão do `DocumentStorage::update` corrigido no M1);
  - auditoria: `quotes.answered` na primeira resposta (com `response_days`), `quotes.updated` (via `Auditable`) nas correções; `quotes.attachment_{uploaded,replaced,removed}` com nome/tamanho, sem `path`.
- `App\Services\Quotes\QuoteDeletionService::delete(Quote)` — `DeletionGuard` + PDF apagado depois do commit.
- **`DocumentStorage` (M1) — generalização mínima** (o M1 está sendo corrigido agora: fazer depois do merge):
  - `store(UploadedFile, Company, string $folder = 'documents')` e `insideCompanyFolder(string $path, Company, string $folder = 'documents')`, com `$folder ∈ {documents, quotes}` (lista fechada; outro valor ⇒ `InvalidArgumentException`);
  - `usedBytes(Company)` = `sum(documents.size)` **+** `sum(quotes.datasheet_size)` da empresa — **a cota é uma só** por empresa (`ehda.documents.company_quota_mb`);
  - `downloadPdf(string $path, string $name, Company, string $folder)` reaproveitado por `download(Document)` e pelo anexo do orçamento: sempre `attachment`, `application/pdf`, `private, no-store` (SEC1-05: nunca `inline`).
- `App\Services\Quotes\QuoteComparison` — seção 2.5 (função pura sobre uma coleção, testável sem HTTP).
- `App\Services\Quotes\SupplierResponseStats::for(Supplier|iterable)` — `answered/requested` e média de `response_days` (uma consulta agregada `count`/`avg` agrupada por fornecedor, para a lista de fornecedores sem N+1).

### 2.4 Regras de data, status e tempo de resposta

- Datas da solicitação e da resposta são **datas locais da empresa** (`Company::today()`, `CompanyClock`); nada em UTC.
- `requested_at`: obrigatório, `≥ 2000-01-01`, **≤ hoje** (local). Data passada é permitida (cadastro de pedidos já feitos — mesmo raciocínio do P1 do M2).
- `answered_at`: obrigatório na devolutiva, `≥ requested_at`, `≤ hoje`. `response_days = answered_at − requested_at` (0 = respondeu no mesmo dia).
- `valid_until`: opcional, `≥ answered_at`.
- Status só muda `awaiting → answered`, pelo `QuoteAnswerService`. Não volta (P7). Correções na devolutiva mantêm `answered` e recalculam `response_days`.
- "Aguardando há N dias" = `today − requested_at` (0 ⇒ "desde hoje").
- Média do fornecedor = média de `response_days` dos respondidos (arredondada a 1 casa: "2,4 dias"); sem respondidos ⇒ "—".

### 2.5 Comparativo — regras (servidor, `QuoteComparison`)

Entrada: `product`, contexto opcional (`tender_item`), período das respostas (`30`, `60`, `all`; padrão `all` — P8) e quantidade `Q`.

1. **Linhas:** todos os orçamentos do produto da empresa — respondidos com `answered_at` no período **e** todos os aguardando (sempre visíveis). **Por fornecedor, só o respondido mais recente** (por `answered_at`, depois `number`); respondidos mais antigos do mesmo fornecedor ficam fora do destaque e aparecem no link "Ver histórico" (lista filtrada por produto + fornecedor) — D7.
2. **`Q` (quantidade do custo total):** contexto escolhido ⇒ quantidade do item do edital; senão parâmetro `quantity` válido (> 0); senão a `reference_quantity` do orçamento mais recente da lista; sem orçamentos ⇒ sem custo total. A unidade exibida acompanha a mesma fonte.
3. **Custo total** = `price × Q + freight` em centavos (`Money`). `freight = 0` ⇒ "Incluso"; `freight` **nulo** ⇒ custo total "—" e a linha **não concorre** ao menor custo (aviso "Frete não informado"); estouro ⇒ "—". O frete é o informado pelo fornecedor para o pedido; quando a `reference_quantity` do pedido ≠ `Q`, a linha mostra "pedido para N un" (P8). **Tributo não entra** no custo ("Tributo exibido como informado pelo fornecedor", como no protótipo).
4. **Destaques** (selo "menor"): menor `price`, menor custo total, menor `lead_time_days`, calculados só entre respondidos com o valor não nulo. **Empate ⇒ todos os empatados recebem o selo** (comparação em centavos/inteiros: 11,2 = 11,20). **Com menos de 2 respondidos não há selos** (não existe "menor" de um só); os cartões de resumo continuam.
5. **Cartões:** "Menor custo total" (valor, fornecedor, custo unitário com frete = total ÷ Q, "e mais N empatados" se houver), "Menor prazo" (dias, fornecedor, preço), "Respostas" ("3 de 4" + "1 aguardando há N dias" pelo mais antigo). Sem respondidos ⇒ "Nenhuma resposta ainda".
6. **Ordem:** respondidos por custo total (nulos por último), depois preço, depois prazo, depois `number`; aguardando no fim, mais antigos primeiro.

### 2.6 Numeração

"ORC-" + `number` com 4 dígitos à esquerda. Busca aceita "ORC-0241", "orc-241", "0241" e "241" (dígitos extraídos → `number = N`) além de nome de produto e fornecedor (`Search::like`).

### 2.7 Exclusão segura — acréscimos à tabela 2.9 do M1 e 2.8 do M2

| Registro | Bloqueado quando | Efeito quando permitido | Entra em |
|---|---|---|---|
| **Orçamento** (novo) | usado em simulação (M4) ou compra (M5) | apaga a linha; PDF apagado depois do commit | **M3** (bloqueios no M4/M5) |
| Fornecedor | tem **qualquer** orçamento (aguardando ou respondido) — "Tem N orçamentos. Desative o fornecedor em vez de excluir." | — | **M3** (+ FK `restrict` em `quotes.supplier_id`) |
| Contato | usado em orçamento: removê-lo no formulário do fornecedor ⇒ `ValidationException` em `SupplierService::syncContacts` ("O contato {nome} está em N orçamentos e não pode ser removido.") — antes de qualquer gravação | — | **M3** (+ FK `restrict` em `quotes.contact_id`) |
| Produto | item de edital (M2) **ou orçamento** ("Tem N orçamentos.") | — | **M3** (+ FK `restrict`) |
| Item do edital | tem orçamento vinculado: não pode sair nem trocar de produto em `TenderService::syncItems` (quantidade/unidade podem mudar) | — | **M3** (+ FK `restrict` em `quotes.tender_item_id`) |
| Edital | algum item com orçamento vinculado (P4) | — | **M3** |

Contato principal com orçamentos: pode deixar de ser principal (o orçamento guarda o `contact_id`, não "o principal").

### 2.8 Factories e seed

- `QuoteFactory` (estados `awaiting()`, `answered(price, leadTime, freight)`, `withAttachment()` gravando PDF mínimo no disco fake, `forTenderItem(TenderItem)`), sempre com contato do mesmo fornecedor e números sequenciais.
- Seed idempotente (empresa A, dados do protótipo): ~12 orçamentos ORC-0231…0241 — Detergente neutro 5 L com 3 respondidos (Limpamais R$ 11,20/10 dias/R$ 320; Brilho Sul R$ 11,80/7/R$ 180; Papel & Cia R$ 12,40/5/Incluso) e 1 aguardando (Cordeiro), vinculados ao **PE 045/2026 · item 1 (400 galões)**; Desinfetante com 2 respondidos + 1 aguardando; 4 aguardando no total; 2 com PDF; **1 empate de preço** proposital (Desinfetante). Empresa B: 2 orçamentos com produtos/fornecedores próprios. Gravação pelos serviços (status, `response_days` e números coerentes), sem auditoria (`withoutModelEvents`).

---

## 3. Rotas, controllers, Form Requests e policy

### 3.1 Rotas — `routes/quotes.php` (acrescentar `'quotes'` ao `foreach` de `bootstrap/app.php`)

Grupo `Route::middleware(['auth', 'company'])`. `{quote}` por UUID (escopo global ⇒ outra empresa = **404**). **Não há rota aninhada** (o orçamento não tem filhos com URL própria); produto, fornecedor, contato e item chegam por UUID no corpo/consulta e são resolvidos no escopo. **Regra para quem mexer depois:** qualquer rota aninhada nova usa `scopeBindings()` + teste A × A' (filho de outro pai da mesma empresa ⇒ 404) — SEC1-07. Toda rota com `->can(...)` e `$this->authorize(...)` no controller.

| Método | URI | Nome | Autorização |
|---|---|---|---|
| GET | `/quotes` | `quotes.index` | `viewAny` (`?tab=&q=&product=&supplier=&tender=&period=&from=&to=`) |
| GET | `/quotes/export` | `quotes.export` | `export` · `throttle:exports` |
| GET | `/quotes/compare` | `quotes.compare` | `viewAny` (`?product=&tender_item=&period=&quantity=`) |
| GET | `/quotes/compare/export` | `quotes.compare.export` | `export` · `throttle:exports` (corte 1.4) |
| GET | `/quotes/create` | `quotes.create` | `create` (`?product=&tender_item=&supplier=&all=1`) |
| POST | `/quotes` | `quotes.store` | `create` |
| GET | `/quotes/{quote}` | `quotes.show` | `view` (tela da devolutiva; campos desabilitados sem `update`) |
| PUT | `/quotes/{quote}/answer` | `quotes.answer` | `update` · `throttle:document-uploads` |
| GET | `/quotes/{quote}/attachment` | `quotes.attachment` | `view` · `throttle:downloads` |
| DELETE | `/quotes/{quote}` | `quotes.destroy` | `delete` |

`/export`, `/compare`, `/create` registradas **antes** de `/{quote}`. Limitadores nomeados do M1 (contadores separados: export não consome download, upload tem o seu — QA1-02/SEC1-02). Nenhuma rota fora de `auth`; nenhuma URL assinada.

### 3.2 Controllers

`QuoteController` (`index`, `export`, `create`, `store`, `show`, `destroy`), `QuoteAnswerController` (`update`, `attachment`), `QuoteComparisonController` (`index`, `export`). Finos: autorizam, validam, chamam serviço, redirecionam com `flash`.

- **Lista (`index`)**: abas com contadores (uma consulta `count … group by status` sobre os mesmos filtros, sem o de status); filtros: `q` (código/produto/fornecedor), `product`, `supplier`, `tender` (UUID do **edital**, via `tenderItem.tender_id`; só com `tenders.view`), período por `requested_at`: `30` (**padrão**, como o protótipo), `90`, `all`, `custom` (`from`/`to`, datas locais) — **aguardando sempre incluídos no padrão** (mesma lógica do P10 do M2, D8). UUID de outra empresa ⇒ lista vazia, sem erro. Ordem `scopeListOrder()`. Paginação 20 `withQueryString()`. Eager load `product`, `supplier`, `contact`, `tenderItem.tender`. Rodapé "8 de 37 orçamentos".
- **Opções dos filtros Produto/Fornecedor** vêm **dos próprios orçamentos** (`distinct` de produtos/fornecedores com orçamento na empresa), nunca do catálogo inteiro — não vaza o cadastro de outro módulo (seção 3.6).
- **Menu:** `config/ehda.php` → item `quotes.index` ganha `'badge' => 'quotes.awaiting'`; `NavigationBadges` resolve `Quote::where('status', awaiting)->count()`; `null` quando 0.
- **Criar (`create`)**: `?product=` (ou `?tender_item=`, que define produto, quantidade e unidade; ou `?supplier=`, que pré-marca o fornecedor) carrega a lista de fornecedores **ativos vinculados ao produto** (`product_supplier`), com contatos; `?all=1` = "Mostrar fornecedores de outros segmentos" (todos os ativos, `limit 200` + aviso — SEC1-03). Cada fornecedor: caixa de seleção, `<select>` de contatos (principal pré-selecionado; telefone/e-mail na opção), selo "Aguardando desde dd/mm" se já houver orçamento aguardando do mesmo produto (permitido — D9). Fornecedor sem contato: caixa desabilitada + "Cadastre um contato antes de solicitar" (link para o fornecedor se `suppliers.update`). Itens de edital oferecidos: itens **deste produto** em editais `scheduled`/`pending`, rótulo "PE 045/2026 · item 1 (400 galões)". Troca de produto = formulário GET "Carregar fornecedores" (Alpine CSP `autoSubmit` no `change` como melhoria; sem JS funciona pelo botão).
- **Detalhe/devolutiva (`show`)**: cabeçalho e resumo da solicitação; formulário da resposta; prévia (seção 4).
- **`store`** redireciona para `quotes.index?tab=awaiting&product={uuid}`; **`answer`** para `quotes.show` com flash e links "Ver comparativo"/"Simular".

### 3.3 Form Requests

| Request | Regras |
|---|---|
| `QuoteIndexRequest` | `tab` in (`all`,`awaiting`,`answered`); `q` max 100; `product`/`supplier`/`tender` uuid nullable; `period` in (`30`,`90`,`all`,`custom`); `from`/`to` `date_format:Y-m-d`, `to ≥ from`, intervalo ≤ 3 anos; `tender` sem `tenders.view` ⇒ removido em `prepareForValidation` |
| `StoreQuoteRequest` | `prepareForValidation`: normaliza decimais com vírgula; remove `tender_item` sem `tenders.view`. `product` required uuid `exists` na empresa; `tender_item` nullable uuid `exists` em `tender_items` da empresa; `requested_at` required `date_format:Y-m-d`, `≥ 2000-01-01`, `≤ hoje local` ("A data da solicitação não pode ser futura."); `reference_quantity` required numeric `gt:0` ≤ 9.999.999.999,999; `unit` nullable max 30; `target_price` nullable numeric `≥ 0` ≤ 99.999.999,99; `target_lead_time_days` nullable integer 0–3650; `target_freight` nullable numeric `≥ 0`; `suppliers` required array **min 1 max 20** ("Selecione ao menos um fornecedor."); `suppliers.*` uuid distinct `exists` na empresa; `contacts` array; `contacts.{uuid}` required para cada fornecedor selecionado, uuid (o vínculo contato ↔ fornecedor é conferido no serviço) |
| `AnswerQuoteRequest` | decimais normalizados; `price` required numeric `gt:0` ≤ 99.999.999,99; `lead_time_days` required integer 0–3650; `freight` nullable numeric `≥ 0` ≤ 99.999.999,99 (texto de ajuda "Use 0 se incluso (CIF)"); `tax_pct` nullable numeric 0–99,99; `answered_at` required `date_format:Y-m-d`, `≥ requested_at` do orçamento, `≤ hoje local`; `valid_until` nullable `≥ answered_at`, `< 2100-01-01`; `file` nullable `extensions:pdf` `mimetypes:application/pdf` `max:10240` + `PdfFile` (mensagem com o tamanho: "O arquivo tem 14,2 MB e o limite é 10 MB."); `remove_attachment` boolean, `prohibited` junto com `file` |

Campos `company_id`, `number`, `status`, `product_id`, `supplier_id`, `contact_id`, `requested_by`, `answered_*`, `response_days`, `datasheet_*` no corpo são ignorados. **Arquivo maior que `post_max_size`:** mapear `PostTooLargeException` (hoje 413 genérico) para voltar à página com o erro do arquivo — pequeno ajuste em `bootstrap/app.php`, válido para M1/M2 também; o input de arquivo não é repovoado (o navegador não permite), então a mensagem diz "selecione o arquivo de novo".

### 3.4 Policy

`QuotePolicy extends CompanyScopedPolicy`, `module()` = `Module::Quotes`. Sobrescreve **só** `create`: além de `quotes.create`, exige **Ver** em Produtos **e** em Fornecedores (sem eles não há como escolher o que cotar nem a quem) ⇒ 403 com mensagem "Para solicitar orçamentos é preciso ver Produtos e Fornecedores." (P1). As demais ações seguem a base (404 entre empresas antes de 403). Atalhos cruzados: "Simular" exige `Route::has('calculator.create')` **e** `price-simulations.index?quote=`.

### 3.5 Auditoria

`quotes.{created,updated,deleted,answered,exported,compare_exported,attachment_uploaded,attachment_replaced,attachment_removed,attachment_downloaded,delete_blocked}`; `suppliers.delete_blocked`/`products.delete_blocked`/`tenders.delete_blocked` com o motivo novo; tentativa de remover contato usado ⇒ `supplier_contacts.delete_blocked` (meta: UUID do contato, sem nome — SEC1-06). Export com `meta.filters` e `meta.rows`. Nunca `path`, conteúdo do PDF, telefone ou e-mail.

### 3.6 Visibilidade cruzada — "Negar Ver" de outros módulos

Regra do M1 (SEC1-01/QA1-01): **dado de outro módulo depende do "Ver" daquele módulo, na tela e no CSV**. Um único ponto decide: `App\Support\Quotes\QuoteVisibility::for(User)` (lê `PermissionResolver` uma vez por requisição) → `suppliers`, `products`, `tenders`, `financials`, `calculator`; views e CSV só consultam esse objeto.

| Sem "Ver" em | Tela (lista, detalhe, comparativo) | CSV (lista e comparativo) | Entrada |
|---|---|---|---|
| **Fornecedores** | nome do fornecedor **continua** (é a identidade do orçamento — P1); **sem** contato (nome, telefone, e-mail), CNPJ, link para o fornecedor e `mailto:`; média de resposta continua (dado de orçamento) | colunas "Contato", "Telefone", "E-mail" ficam **fora do cabeçalho** | `create`/`store` → 403 (3.4) |
| **Produtos** | nome do produto continua; **sem** termo de referência e link para o produto | sem coluna de especificação (o CSV não a tem de qualquer forma) | `create`/`store` → 403 |
| **Editais** | coluna/campo "Edital" some; filtro Edital some e `?tender=` é ignorado; contexto do comparativo some e `?tender_item=` é ignorado (usa `quantity`) | colunas "Edital" e "Item" fora do cabeçalho | `tender_item` ignorado no `store` |
| **Margens e valores financeiros** | o M3 **não tem margem**: preço, frete, tributo e custo total são cotação, visíveis com "Ver Orçamentos" (P2). Nenhuma tela/CSV do M3 calcula margem; "Simular" leva ao M4, que aplica a regra lá | idem | — |
| **Calculadora** | botão "Simular" some | — | — |

Opções dos filtros Produto/Fornecedor vêm dos orçamentos (3.2), então não listam o catálogo de quem não pode vê-lo. Nas telas de **outros módulos**, tudo de orçamento (colunas, blocos, botões) exige `quotes.view` (e `quotes.create` para "Solicitar").

### 3.7 Exportação CSV

`CsvExporter` do M1 (BOM, `;`, neutralização de fórmula), mesmo `filter()` da lista. Valores com vírgula decimal sem separador de milhar ("4800,00") — o Excel pt-BR lê como número (D10). Colunas: Código; Produto; Unidade; Quantidade de referência; Fornecedor; Contato¹; Telefone¹; E-mail¹; Edital²; Item²; Solicitado em; Status; Preço-alvo; Preço unitário; Prazo (dias); Frete; Tributo (%); Custo total do pedido (preço × quantidade de referência + frete); Respondido em; Tempo de resposta (dias); Validade da proposta; Anexo (Sim/Não); Solicitado por. ¹ só com `suppliers.view`; ² só com `tenders.view`. Comparativo: mesmas colunas de valor + "Custo total (Q)", "Menor preço/Menor custo/Menor prazo" (Sim/Não). O comparativo exporta de uma coleção: acrescentar `CsvExporter::fromIterable()` (o atual recebe `Builder`).

---

## 4. Telas (`design/canvas/` + `Resp15–18`) e responsividade

Comum: `<x-layouts.app>` + `<x-page-header>`; botões só com `@canModule('quotes', ação)` (apresentação); datas `d/m/Y`; dinheiro `Money::format`; selos por token de status; estado vazio com chamada para "Solicitar orçamento"; `x-flash` para bloqueios; componentes do M1 (`form/*`, `empty-state`, `list-footer`, `row-actions`, `form-actions` fixo no rodapé < 1024, `pagination`). Novos: `components/quotes/status-badge`, `components/quotes/money` (valor ou "—"/"Incluso"), `components/quotes/lowest-badge`.

| Tela | Protótipo | Conteúdo | 390 px | 768 px | 1440 px |
|---|---|---|---|---|---|
| Orçamentos — lista | `Orcamentos`, `Resp15Orcamentos` | Abas Todos/Aguardando feedback/Respondido com contadores; busca; filtros Status, Produto, Fornecedor, Edital², Solicitado em (30/90/todos/personalizado) + "Limpar filtros"; colunas Produto + código, Fornecedor, Solicitado, Status (aguardando: "há N dias"), Preço unit., Prazo, Frete, Respondido (+ "N dias"); ações por linha: aguardando → **Registrar devolutiva** (`update`); respondido → **Comparar**, **Simular** (M4); botões Comparativo por produto, Solicitar orçamento, Exportar | status em pílulas; card por orçamento com preço, prazo, frete, datas e ações (nenhuma coluna some) | cards em 2 colunas | tabela |
| Solicitar orçamento | `OrcamentoSolicitar`, `Resp16` | **1. O que cotar:** Produto/serviço* (+ "Lista os fornecedores que oferecem este produto"), Edital relacionado² (opcional), Data da solicitação* (padrão hoje), Quantidade de referência* + unidade, termo de referência (só com `products.view`); **2. Fornecedores (N selecionados):** "Será criado um orçamento por fornecedor, com status 'Aguardando feedback'", linhas com caixa, nome, select de contato (telefone · e-mail), selo "Aguardando desde…", fornecedor sem contato desabilitado, "Mostrar fornecedores de outros segmentos"; **3. Condições pedidas** (opcional): Preço-alvo unitário, Prazo desejado, Frete esperado; botão **"Criar N solicitações"** (contagem em Alpine CSP; o servidor decide) | 1 coluna; fornecedores em lista de toque (linha inteira 44 px); **Criar fixo no rodapé** | 2 colunas no bloco 1 | 2 colunas |
| Registrar devolutiva / detalhe | `OrcamentoDevolutiva`, `Resp17` | Cabeçalho "ORC-0241" + selo; **Solicitação** (Código, Produto, Fornecedor, Contato¹, Solicitado em + por, Edital², Quantidade de referência, condições pedidas); **Resposta do fornecedor** ("Ao salvar, o status muda para 'Respondido'"): Preço unitário*, Prazo de entrega*, Frete ("Use 0 se incluso (CIF)"), Tributo destacado %, Data da resposta*, Validade da proposta; **Ficha técnica**: arquivo atual (nome · tamanho · Baixar) + Substituir/Remover, ou input PDF; erro do upload visível ao lado do campo com o tamanho; **Prévia** (calculada no **servidor** com os valores salvos — D11): Preço vs. alvo (+1,3% / R$ 0,15), Melhor preço atual do produto (outros respondidos), Custo total (Q un + frete); links Ver comparativo, Simular na calculadora; `mailto:` "Enviar pedido por e-mail" (aguardando, contato com e-mail, `suppliers.view` — P3); Excluir (`delete`) | 1 coluna; erro de upload visível; prévia abaixo; **Salvar fixo no rodapé** | 2 colunas; prévia abaixo | formulário + prévia lateral |
| Comparativo por produto | `OrcamentoComparativo`, `Resp18` | Produto/serviço (select dos produtos **com orçamento**), Contexto² (Sem edital / itens do produto), Quantidade (quando sem contexto), Período das respostas (30/60/todos); Solicitar a outro fornecedor (`create`, leva produto/item); Exportar; colunas Fornecedor (código + "respondido dd/mm"), Status, Preço unit. (selo), Frete, Tributo, Prazo (selo), Custo total (Q un) (selo), Anexo (PDF), ação Simular / Registrar devolutiva; nota "Custo total = preço unitário × quantidade de referência + frete. Tributo exibido como informado pelo fornecedor."; cartões Menor custo total, Menor prazo, Respostas | **destaques sobem para o topo**; um card por fornecedor com os selos | cards em 2 colunas, cartões no topo | tabela + cartões abaixo |
| Fornecedores (M1) | `Fornecedores` | coluna **Orçamentos resp./solic.** ("14 / 15") e botão **Orçamento** (`quotes.create?supplier=`) | no card | | |
| Fornecedor — detalhe (M1) | `FornecedorDetalhe` | "Cadastrado em … · N orçamentos solicitados", **Tempo médio de resposta**, botão **Solicitar orçamento**; coluna **Último orçamento** nos produtos ("R$ 11,80 · 18/11/2026" / "Sem orçamento"); bloco **Orçamentos recentes** (5) + "Ver todos" (`quotes.index?supplier=`) | blocos empilhados | | |
| Edital — dados e itens (M2) | `EditalDetalhe` | coluna **Orçamentos** por item ("3 respondidos", "2 respondidos · 1 aguardando", "Nenhum") com **Comparar** (`quotes.compare?product=&tender_item=`) ou **Solicitar** (`quotes.create?tender_item=`); Resumo **Orçamentos** ("9 respondidos · 2 aguardando") — contagens por `withCount` agrupado, sem N+1 | no card do item | | |

¹ só com `suppliers.view`; ² só com `tenders.view` (seção 3.6). Alvos ≥ 44 px abaixo de 1024; sem rolagem horizontal (inclusive textos longos sem espaço — `[overflow-wrap:anywhere]`, QA1-04); nenhuma informação da tabela some no card; nenhum hexadecimal nas views; nenhuma requisição externa.

---

## 5. Testes obrigatórios (Pest)

Padrão M0–M2: dados de outras empresas criados **antes** do `actingAs`; helpers `memberFor`, `companyAdminFor`, `platformAdmin`, `roleOf`; `Storage::fake('local')`; `travelTo`.

### 5.1 Isolamento A × B — `tests/Feature/Tenancy/QuotesIsolationTest.php`

1. **Inventário de rotas:** dataset com todas as rotas `quotes.*`; falha se surgir rota `quotes.*` fora dele.
2. Admin da A em toda rota com `{quote}` usando UUID da B → **404** (show, answer, attachment, destroy; HTML e JSON); orçamento e PDF da B intactos.
3. **IDs de outra empresa no corpo:** `store` da A com `product`, `suppliers[]`, `contacts[...]`, `tender_item` da B (cada um isolado e misturado a UUIDs válidos da A) → erro de validação e **nenhum** orçamento criado (transação inteira desfeita).
4. **A × A' (mesma empresa):** contato de **outro fornecedor** da A → erro; item de edital de **outro produto** → erro; fornecedor inativo → erro.
5. Lista, abas, contador do menu, opções dos filtros, comparativo e CSVs da A sem nada da B; filtros `?product=`, `?supplier=`, `?tender=`, `?tender_item=` com UUID da B → vazio/estado vazio, sem 500.
6. `company_id`, `number`, `status`, `answered_by`, `response_days`, `datasheet_path`, `supplier_id`, `contact_id` no corpo são ignorados.
7. Numeração independente: A e B podem ter ORC-0001; criação concorrente simulada (duas chamadas seguidas na mesma transação de teste) gera números consecutivos sem repetir.
8. Admin da plataforma → **404** em todas as rotas do inventário.
9. PDF gravado em `companies/{uuid da A}/quotes/{uuid}.pdf`; `datasheet_path` adulterado (outra empresa, `..`, pasta `documents/`) → download 404.

### 5.2 Permissões — `tests/Feature/Permissions/QuotesPermissionTest.php`

Dataset ação × rota com perfil vazio + `PermissionManager`:
- sem `quotes.view` → 403 em lista, comparativo, detalhe, anexo; item fora do menu e sem contador;
- só `view` → 200 em lista/comparativo/detalhe (campos desabilitados, sem "Salvar"); 403 em create/store/answer/destroy/export;
- cada ação sozinha libera só a sua rota; `deny` individual sobre perfil que permite → 403; `allow` sobre perfil que nega → passa;
- Operador padrão: solicita e registra devolutiva; 403 em excluir e exportar; sem botões no HTML;
- `quotes.create` **sem** `products.view` ou **sem** `suppliers.view` → 403 em create/store (3.4);
- **"Negar Ver" cruzado** (lista, detalhe, comparativo, CSV da lista e do comparativo): sem `suppliers.view` → nenhum nome/telefone/e-mail de contato nem CNPJ no HTML e nas colunas do CSV (cabeçalho sem "Contato"), nome do fornecedor presente; sem `tenders.view` → nenhum número de edital no HTML/CSV, `?tender=`/`?tender_item=` ignorados, `tender_item` no `store` ignorado; sem `products.view` → termo de referência ausente; sem `price-simulations.index?quote=` (ou sem a rota) → "Simular" ausente; **nenhuma tela/CSV do M3 contém "Margem"** (com e sem `financials`);
- telas de outros módulos: colunas/blocos de orçamento em Fornecedores, FornecedorDetalhe e EditalDetalhe somem sem `quotes.view`; "Solicitar"/"Orçamento" somem sem `quotes.create`.

### 5.3 Solicitar — `tests/Feature/Quotes/QuoteRequestTest.php`

3 fornecedores ⇒ 3 orçamentos `awaiting`, números consecutivos, mesmo `requested_at`/quantidade/condições, `requested_by`; contato padrão = principal, contato escolhido respeitado; a partir de item de edital: produto, quantidade e unidade herdados; unidade vazia ⇒ do produto; nenhuma unidade ⇒ erro; quantidade com vírgula ("12,5"); quantidade 0/negativa → erro; data futura → erro; data passada → aceita; 0 e 21 fornecedores → erro; fornecedor sem contato não aparece selecionável e forçado → erro; fornecedor "de outro segmento" (`all=1`) aceito **sem** criar vínculo `product_supplier`; orçamento aguardando já existente → aceito e selo exibido; falha no 3º fornecedor ⇒ nenhum criado.

### 5.4 Devolutiva e upload — `tests/Feature/Quotes/QuoteAnswerTest.php` + `QuoteAttachmentSecurityTest.php`

- Salvar → `answered`, `answered_at`, `answered_by`, `response_days` (mesmo dia = 0; 17→19/11 = 2); `answered_at` < `requested_at` ou futura → erro; `valid_until` < `answered_at` → erro; preço 0 → erro; frete vazio = nulo ("Não informado"), 0 = "Incluso"; tributo 100 → erro; corrigir devolutiva mantém `answered`, audita `quotes.updated`, recalcula `response_days`.
- **Upload:** PDF válido gravado com nome UUID e `datasheet_original_name` saneado; casos maliciosos do 5.5 do M1 (PHP renomeado, MIME falso, `.pdf.php`, vazio, 10 MB + 1 byte, nomes hostis) → 422, nada no disco nem no banco, **dados digitados mantidos** (old input) e mensagem com o tamanho; trocar o PDF apaga o antigo **depois** do commit; falha na transação apaga o novo; `remove_attachment` apaga o arquivo; `remove_attachment` + `file` juntos → erro.
- **Cota:** com `company_quota_mb` baixo, documentos gerais + PDFs de orçamento somam na mesma cota; envio que ultrapassa → erro "cota", nada gravado; troca que libera o tamanho antigo cabe; uso da empresa B não afeta a A.
- **Download:** `application/pdf`, `attachment` (nunca `inline`), `private, no-store`, nome original, auditoria `quotes.attachment_downloaded`; arquivo sumido → 404.
- **Throttle:** `quotes.answer` no limitador `document-uploads` (compartilhado com `documents.store`); `quotes.attachment` em `downloads`; `quotes.export` em `exports`; 60 downloads não bloqueiam um export (contadores separados).
- Concorrência: duas devolutivas seguidas no mesmo orçamento → a segunda é correção (sem segundo `quotes.answered`).

### 5.5 Comparativo — `tests/Unit/Quotes/QuoteComparisonTest.php` + `tests/Feature/Quotes/QuoteComparisonPageTest.php`

Dataset sobre `QuoteComparison` (sem HTTP):
- **empates:** dois preços 11,20 (um gravado como "11.2") → os dois com selo de menor preço; empate de custo total (preços e fretes diferentes, mesmo total) → os dois com selo, cartão "e mais 1 empatado"; empate de prazo → os dois;
- **nulos:** frete nulo → custo "—", fora do menor custo, mas concorre a menor preço/prazo; tributo nulo → "—"; todos com frete nulo → sem selo de custo e cartão "—"; só aguardando → sem selos, "Nenhuma resposta ainda", "0 de 2"; **um só respondido → nenhum selo**; frete 0 → "Incluso" e soma 0;
- `Q`: do contexto (item do edital) > `quantity` válido > referência do mais recente; `quantity=0`, negativo ou texto → ignorado; pedido com referência ≠ `Q` → "pedido para N un";
- custo em centavos exato (11,20 × 400 + 320,00 = 4.800,00; 0,333 × 3 = 1,00 com arredondamento definido); estouro de inteiro → "—" sem exceção;
- só o respondido mais recente por fornecedor; período 30/60/todos por `answered_at` no fuso da empresa; aguardando sempre presentes; ordem da seção 2.5;
- cartão "1 aguardando há 2 dias" com `travelTo` na virada do dia local.
Página: produto sem orçamento → estado vazio; produto da B → estado vazio; seed reproduz o protótipo (Limpamais menor preço e menor custo R$ 4.800,00; Papel & Cia menor prazo 5 dias; "3 de 4").

### 5.6 Lista, CSV, tempo de resposta

- Abas e contadores coerentes com filtros; padrão "30 dias" inclui aguardando antigo; busca por "ORC-0241", "241", produto, fornecedor; filtros produto/fornecedor/edital/período (`custom` com o dia inteiro local); paginação com query string; contador do menu = aguardando.
- CSV: BOM, `;`, cabeçalho pt-BR, mesmos filtros da lista, só a empresa, decimal com vírgula, nome `=HYPERLINK(...)`/`@SUM` neutralizado, colunas condicionais (3.6), `quotes.exported` com `rows`; comparativo com as mesmas regras.
- Tempo de resposta: média do fornecedor com 0, 2 e 5 dias = 2,3; sem respondidos "—"; coluna "14 / 15" na lista de fornecedores sem N+1 (contagem de consultas).

### 5.7 Exclusão segura — `tests/Feature/Quotes/QuoteDeletionTest.php` + acréscimos em testes do M1/M2

Excluir orçamento apaga linha e PDF (depois do commit) e audita; **fornecedor** com orçamento aguardando **ou** respondido → bloqueado com a mensagem e `suppliers.delete_blocked`; desativar continua permitido; **contato** usado → removê-lo no formulário do fornecedor dá erro e **nada** muda (nem os outros contatos, nem o principal); contato não usado continua saindo; **produto** com orçamento → bloqueado; **item de edital** com orçamento → não sai nem troca de produto (quantidade pode mudar); **edital** com item com orçamento → bloqueado; FKs `restrict` impedem exclusão direta por query (teste de banco).

### 5.8 Arquitetura, auditoria, seed

- Rotas `quotes.*` com `auth`, `company`, `can:`; `export`/`attachment`/`answer` com os limitadores nomeados; `Quote` com `BelongsToCompany` + `GuardsDeletion`; campos da 2.1 fora do `$fillable`; controllers sem `Storage`/`DB`; nenhuma resposta de PDF com `inline`.
- Auditoria de toda escrita com `company_id` certo; sem `path`, telefone ou e-mail em `meta`.
- Seed: contagens das duas empresas, idempotente, números coerentes, 4 aguardando na A, PDFs na pasta da empresa.

---

## 6. Critérios de aceite (verificáveis)

| # | Critério | Como verificar |
|---|---|---|
| A1 | Suíte verde | `php artisan test` sem `skip`, `npx vitest run`, `vendor/bin/pint --test` |
| A2 | Migration reversível | `migrate:fresh --seed` → `migrate:rollback --step=1` → `migrate` (SQLite; MySQL no `hostinger-dev`) |
| A3 | Isolamento | `QuotesIsolationTest` verde com inventário completo; como `a1`, nada da B em lista, abas, menu, comparativo, CSV; UUID da B na URL → 404; UUIDs da B no formulário → erro sem criar nada |
| A4 | Permissões | `QuotesPermissionTest` verde; `a2` (Operador) solicita e registra devolutiva, não vê Excluir/Exportar e recebe 403 ao forçar |
| A5 | Solicitar | escolher Detergente + 2 fornecedores (um com contato não principal) → 2 orçamentos "Aguardando feedback" com códigos consecutivos e o contato escolhido; a partir do item 1 do PE 045 → 400 galões preenchidos |
| A6 | Devolutiva + PDF | registrar preço/prazo/frete/tributo/data + PDF → "Respondido", "2 dias" de resposta, PDF baixa como `attachment`; PDF de 14 MB → mensagem "o arquivo tem 14,… MB e o limite é 10 MB" com os outros campos preservados; arquivo em `storage/app/private/companies/{uuid}/quotes/` |
| A7 | Cota | com `EHDA_DOCUMENTS_QUOTA_MB` baixo, PDF de orçamento recusado quando documentos + orçamentos passam do teto |
| A8 | Lista | abas com contadores, filtros (status, produto, fornecedor, edital, período), busca por código, contador "8" no menu igual aos aguardando |
| A9 | Comparativo | com o seed: Limpamais com selos de menor preço e menor custo (R$ 4.800,00), Papel & Cia com menor prazo (5 dias), "3 de 4 · 1 aguardando há N dias"; empate do Desinfetante mostra dois selos; "Simular" só aparece quando o M4 existir |
| A10 | "Negar Ver" | Gestor com "Negar Ver" em Fornecedores: lista/comparativo/CSV sem contato; em Editais: sem número de edital; nenhuma tela/CSV do M3 mostra margem |
| A11 | Exclusão segura | fornecedor, contato, produto, item de edital e edital com orçamento não saem (mensagens da tabela 2.7); orçamento excluído leva o PDF |
| A12 | CSV | abre no Excel/LibreOffice pt-BR com números reconhecidos; fórmula neutralizada; `quotes.exported` |
| A13 | Auditoria | toda escrita do M3 (criar, responder, corrigir, anexo, excluir, exportar, bloqueio) gera linha com `company_id` certo |
| A14 | Telas cruzadas | Fornecedores "resp./solic.", FornecedorDetalhe "Último orçamento"/"Orçamentos recentes", EditalDetalhe coluna "Orçamentos" + Comparar/Solicitar (ou registrado como adiado, seção 1.4) |
| A15 | Responsivo | QA em **390, 768, 1440 px** contra `Orcamentos`, `OrcamentoSolicitar`, `OrcamentoDevolutiva`, `OrcamentoComparativo` e `Resp15–18`: cards sem perder campo, status em pílulas, fornecedores em lista de toque, Criar/Salvar fixos no rodapé, destaques no topo do comparativo no celular, alvos ≥ 44 px, sem rolagem horizontal, sem violação de CSP |
| A16 | Tradução e dependências | `TranslationKeysTest` verde; nenhum pacote novo; `composer audit` e `npm audit --audit-level=high` limpos |

---

## 7. Decisões deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | Tabela única `quotes`; solicitação e devolutiva na mesma linha; status só `awaiting → answered` pelo serviço | ADR-0008. |
| D2 | "Edital relacionado" = `tender_item_id` (mesmo produto), não `tender_id` | O protótipo vincula ao item ("PE 045 · item 1 · 400 galões"); dá a quantidade de referência e o contexto do comparativo. |
| D3 | Envio do pedido = registro interno, sem e-mail do servidor | ADR-0014 e protótipo; `mailto:` opcional (P3). |
| D4 | PDF do orçamento em colunas de `quotes` (não em `documents`), pelo mesmo `DocumentStorage`/`PdfFile`, pasta `quotes/`, **cota única** por empresa | `documents` é de documentações (ADR-0006) e o escopo `general()` usa `tender_id` nulo — um PDF de orçamento lá viraria "documento geral". Um único ponto de arquivo e de cota. |
| D5 | Valores em centavos inteiros (`Money`), sem `float` nem pacote | Empates exatos (11,2 = 11,20); bcmath não garantido no ambiente. |
| D6 | Solicitar a fornecedor "de outro segmento" não cria vínculo produto ↔ fornecedor | Vincular é decisão do cadastro (M1, `products.update`/`suppliers.update`). |
| D7 | Comparativo: respondido mais recente por fornecedor; aguardando sempre visíveis; frete nulo fora do menor custo; < 2 respondidos sem selos; empate ⇒ selo para todos | Evita destacar proposta velha ou incompleta; regra simples de explicar e testar. |
| D8 | Lista: padrão "últimos 30 dias" (protótipo) com aguardando sempre incluídos | Nenhum pedido sem resposta some da vista. |
| D9 | Novo pedido ao mesmo fornecedor/produto com outro aguardando é permitido, com selo | Reenvio é comum; bloquear atrapalha. |
| D10 | CSV com vírgula decimal e sem milhar | Excel pt-BR com `;` lê como número. |
| D11 | Prévia da devolutiva calculada no servidor com os valores salvos (sem cálculo em JS) | SPEC 5: o front só exibe; evita duas implementações da conta. |
| D12 | `response_days` gravado | Média por fornecedor portátil (SQLite/MySQL) e barata. |
| D13 | Opções de filtro de produto/fornecedor vêm dos orçamentos | Não vaza catálogo de módulo sem "Ver" (SEC1-01). |

## 8. Perguntas para o diretor de TI

| # | Pergunta | Padrão proposto se não houver resposta |
|---|---|---|
| P1 | "Negar Ver" em **Fornecedores/Produtos**: o nome do fornecedor e do produto é a identidade do orçamento. Mostrar o nome e esconder o resto (contato, CNPJ, termo de referência, links), ou esconder também o nome ("Fornecedor oculto")? E solicitar exige Ver nos dois módulos? | Mostrar só o nome; contato/CNPJ/termo/links ocultos na tela e no CSV; **solicitar exige Ver em Produtos e Fornecedores** (403). |
| P2 | Preço, frete e custo total do orçamento contam como "valores de compra" do ADR-0012 (ocultos sem "Margens e valores financeiros")? Se sim, o Operador padrão (sem `financials`) registraria uma devolutiva que não consegue ver. | **Não**: são cotação, visíveis com "Ver Orçamentos". Margem só no M4/M5. `QuoteVisibility` deixa a troca em um lugar se a resposta for "sim". |
| P3 | Envio do pedido ao fornecedor: só registro interno, ou também um link `mailto:` (abre o e-mail do usuário com assunto/texto prontos; o servidor não envia)? | Registro interno **+ `mailto:`** (sem custo, sem serviço externo; cortável). E-mail automático pelo SMTP fica fora do MVP. |
| P4 | Item de edital com orçamento vinculado: bloquear remoção do item e exclusão do edital (como proposto), ou desvincular (`nullOnDelete`) e manter o orçamento sem edital? | **Bloquear** (histórico não se apaga; o edital sem resultado ainda pode ser excluído depois de excluir os orçamentos). |
| P5 | Colunas fora da SPEC 4: `number` (ORC-0241), `tender_item_id` (em vez de edital), `requested_by`, `answered_by`, `reference_quantity`, `unit`, `target_price`, `target_lead_time_days`, `target_freight`, `valid_until`, `response_days`, `datasheet_original_name`, `datasheet_size`; `tax` → `tax_pct`; `requested_at`/`answered_at` como **data** (sem hora). Atualizar a SPEC? | Sim, o diretor atualiza a SPEC 4 ao aceitar o plano. |
| P6 | Um único PDF por orçamento (proposta **ou** ficha técnica), ou dois campos? | Um PDF (SPEC `datasheet_path`); dois anexos depois do MVP. |
| P7 | Fornecedor que nunca responde: o orçamento fica "Aguardando" até ser excluído (só Gestor/Admin excluem). Criar status "Sem resposta/Cancelado"? Permitir editar a **solicitação** (contato, quantidade, condições) enquanto aguarda? | Sem status novo (ADR-0008); sem edição da solicitação no MVP — corrigir = excluir e solicitar de novo. A devolutiva pode ser corrigida. |
| P8 | Comparativo: quantidade do custo total = item do edital escolhido, senão a do pedido mais recente (editável); frete usado como informado mesmo se o pedido foi para outra quantidade (com aviso "pedido para N un"); período padrão "Todos". | Como proposto. |
| P9 | Lista: período padrão "Últimos 30 dias" (protótipo), mas aguardando sempre visíveis mesmo mais antigos. | Como proposto. |
| P10 | Cota: PDFs de orçamento entram na **mesma** cota de documentos da empresa (`EHDA_DOCUMENTS_QUOTA_MB`, padrão 500 MB)? | Sim, cota única (o disco do Hostinger é um só). |

## Respostas do diretor de TI (28/11/2026)

Todos os padrões propostos (P1–P10) aprovados como estão. Observações:
- P2: valores de cotação ficam visíveis com "Ver Orçamentos"; manter `QuoteVisibility` como ponto único caso o cliente peça para tratar como valor financeiro.
- P3: registro interno + `mailto:`; e-mail automático vai para o backlog pós-MVP.
- P5: SPEC 4 atualizada pelo diretor no aceite do plano.
- P7: status "Sem resposta/Cancelado" vai para o backlog; reavaliar com o uso real.

## Implementação (02/12/2026, agentes `dev-backend` + `dev-frontend`)

Branch `master`, sobre M0–M2 aceitos.

### O que foi feito

- **Banco:** migration `2026_11_30_000001_create_quotes_table` (FKs `restrictOnDelete` para produto, fornecedor, contato e item de edital; único `(company_id, number)`), reversível (`migrate:rollback --step=1` testado).
- **Domínio:** `Quote` (`BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion`), `QuoteStatus`, `Money` (centavos inteiros, sem float), `QuoteNumberer` (ORC-NNNN por empresa, com lock), `QuoteRequestService`, `QuoteAnswerService`, `QuoteComparison`, `QuotePolicy`, `QuoteVisibility` (ponto único do "Negar Ver" entre módulos).
- **Rotas (10, `routes/quotes.php`):** lista, exportação CSV, solicitar, registrar devolutiva, anexo (download/pré-visualização no servidor), comparativo (+CSV), exclusão. Limiters nomeados `exports`, `document-uploads`, `downloads`; `scopeBindings()` nas rotas aninhadas.
- **Telas:** lista, solicitar, detalhe/devolutiva e comparativo (mobile em cartões, menor custo/prazo em destaque). Selo de pendentes no menu.
- **Regras de exclusão (tabela 2.7):** fornecedor, contato, produto, item e edital com orçamento são bloqueados; contato removido pela edição do fornecedor também (auditado `supplier_contacts.delete_blocked`).
- **PDF:** `DocumentStorage` generalizado por pasta (`DOCUMENTS`/`QUOTES`) e `createWithQuota()` com `$freedBytes` para substituição; cota única da empresa.
- **Seed:** `QuotesSeeder` (A: 11 orçamentos, 4 aguardando, 3 PDFs no total com B; empate de preço no Desinfetante; B: 2), idempotente.
- **Testes:** isolamento A×B, permissões e "Negar Ver", IDs de outra empresa, upload/cota/segurança do PDF, CSV com neutralização de fórmulas, comparativo (empates, frete nulo, menos de 2 respostas), bloqueios de exclusão, arquitetura e seed. Suíte: 1034 passando; Pint e `npm run build` limpos; `migrate:fresh --seed` e rollback OK.
- **QA visual:** 4 telas em 390 e 1440 px sem rolagem horizontal (ajustados botões e espaçamento da tabela da lista em 1024–1440 px; corrigido plural de "aguardando há N dias" no comparativo).

### Desvios

- Seed usa a Hidroclean (e não a Papel & Cia) como fornecedora do caso do protótipo, por conflito de contato já existente no seed do M1.
- Filtro de período personalizado usa `whereDate` (comparação por string falhava no mesmo dia em SQLite).
- Testes do M1/M2 ajustados por causa do novo módulo: varredura de isolamento, navegação, contagem de arquivos do seed, `DocumentTest` e `TendersCrossModuleTest` (assinatura do `DocumentStorage`).

### Pendências

- Mapeamento de `PostTooLargeException` para mensagem amigável (a validação de tamanho cobre o caso normal).
- Item 9 do plano: colunas/bloqueios cruzados em outros módulos além dos listados, `SupplierResponseStats` e tempo médio de resposta ficam para depois.
- Link "Ver histórico" (por produto/fornecedor) não implementado.
- "Simular" só aparece quando a rota `price-simulations.index` existir (M4).

## Aceite do diretor de TI (02/12/2026)

**Status: Aceito.** Processo enxuto (ADR-0015 rev. 02/12): implementação com Sonnet → revisão única com Sonnet (`M03-revisao.md`, aprovado sem achados alto/médio) → aceite, sem rodada de correção.

- Verificado: 1034 testes verdes, Pint limpo.
- Backlog: REV3-01 (número ORC reutilizado se o último for excluído — aceito, conforme plano), REV3-02 (comparativo carrega todos os orçamentos do produto — paginar/limitar se o volume crescer), **REV3-03 (quantidade "1.234" lida como 1,234 — convenção do M2; revisar a entrada de números no padrão brasileiro antes do lançamento, M6/M8)**, pendências da seção "Implementação" (estatísticas de resposta, "Ver histórico", `PostTooLargeException`).
- Nota de processo: mensagens de commit do M3 saíram em português; o padrão do projeto é inglês — reforçado no prompt dos próximos devs.
