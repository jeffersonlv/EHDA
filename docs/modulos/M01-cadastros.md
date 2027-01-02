# M01 — Cadastros

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. Órgãos, produtos, segmentos, fornecedores e documentos estão no código (`PublicBodyController`, `ProductController`, `SupplierController`, `DocumentController`). Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015) · **Data:** 2026-11-27 · **Situação:** plano pronto para `dev-backend` e `dev-frontend`
- **Linha do roadmap (SPEC 8):** órgãos, segmentos, produtos/serviços, fornecedores + contatos, documentos gerais.
- **Base:** M0 aceito (`84e3ece`). Este plano reaproveita o que já existe e **não** altera o motor de permissões, a trait `BelongsToCompany` nem a `CompanyScopedPolicy`.
- **Este plano não contém código de produção.** Código em inglês; textos da interface em pt_BR via `lang/`.
- **Tamanho:** pensado para uma sessão de dev. Tudo que depende de editais, orçamentos ou pós-venda fica explicitamente para M2+ (seção 1.2).

---

## 1. Escopo e ADRs

### 1.1 Dentro do M1

1. **Órgãos públicos** (`public_bodies`): nome, unidade compradora, UASG (6 dígitos, **única por empresa**). Uma linha por UASG (ADR-0013).
2. **Segmentos** (`segments`): nome único por empresa.
3. **Produtos/serviços** (`products`): segmento, nome, tipo (`product`/`service`), unidade, termo de referência (descrição + especificação), vínculo N:M com fornecedores.
4. **Fornecedores** (`suppliers`): nome fantasia, razão social, CNPJ (numérico ou alfanumérico, `App\Rules\Cnpj`), **N contatos** (nome, telefone, celular/WhatsApp, e-mail) com **no máximo um principal** — e exatamente um quando houver contatos (ADR-0005, 0013); vínculo N:M com produtos.
5. **Documentações gerais** (`documents` com `tender_id` nulo, ADR-0006): upload de PDF privado, validade (opcional = "Indeterminada"), situação calculada (válido / vencendo / vencido) pelos **dias de alerta** da empresa, substituir arquivo, download por rota com policy.
6. Em todos: lista com busca, filtros e paginação; criar, editar, excluir e exportar CSV conforme as cinco ações do ADR-0012; exclusão segura (seção 2.9); auditoria de toda escrita e exportação.
7. Pendências do M0 que vencem agora: **S-07/SEC-03** (teste de arquitetura "rota sem login exige URL assinada") e acender os itens de menu de Órgãos, Fornecedores, Produtos e Documentações (D9 do M0) com o contador de documentos.

### 1.2 Fora do M1

| Item | Módulo |
|---|---|
| Colunas "Editais" e "Último edital" (Órgãos); aba "Específicas de editais", "Usado em N editais", alerta "vinculada a editais com sessão futura" e vínculo documento ↔ edital (Documentações) | M2 |
| FK de `documents.tender_id` → `tenders.id` (a coluna nasce agora, nula, sem FK) | M2 |
| Coluna "Orçamentos resp./solic.", botão "Orçamento"/"Solicitar orçamento", bloco "Orçamentos recentes" (Fornecedores) e "Último orçamento" (produtos do fornecedor) | M3 |
| Bloqueios de exclusão por orçamento/edital/simulação/compra (a regra está definida em 2.9; o código entra com cada tabela) | M2–M5 |
| Aviso de vencimento por **e-mail** e tela para editar `document_alert_days` | M6 (Configurações/alertas) — ver P1 |
| Margens e valores financeiros | Não há valor monetário em nenhum cadastro do M1; nenhuma exportação do M1 depende de `financials` |

### 1.3 ADRs

| ADR | Status | Uso no M1 |
|---|---|---|
| 0002 Stack | Aceita | Blade + Alpine CSP + Tailwind; nenhum pacote novo. |
| 0003 Isolamento | Aceita | `BelongsToCompany` + `HasPublicUuid` em todos os models; 404 entre empresas; arquivos em `storage/app/private/companies/{uuid}/documents/`; teste A × B em **toda** rota nova. |
| 0005 Contatos 1:N | Aceita | `supplier_contacts` com principal. |
| 0006 Documentos gerais/específicos | Aceita | Tabela única `documents`; M1 só gerais (`tender_id` nulo). |
| 0009 Responsivo | Aceita | Seção 4. |
| 0012 Permissões | Aceita | Módulos `public_bodies`, `products` (produtos **e** segmentos), `suppliers` (fornecedor **e** contatos), `documents`; ações view/create/update/delete/export. |
| 0013 Suposições de UX | Aceita | Um órgão por UASG; contatos com telefone, celular/WhatsApp e e-mail; dias de alerta nas configurações da empresa. |
| 0014 Hostinger | Aceita | Storage local privado; CSV em stream; consultas paginadas. |
| 0015 Processo | Aceita | Fluxo e definição de pronto. |

**Nenhum ADR em "Proposta" é usado. Nada bloqueado.**

---

## 2. Banco de dados, models e regras

Convenções do M0: `id` interno, `uuid` v4 público (`HasPublicUuid`), `company_id` via `BelongsToCompany` (nunca no `$fillable`, nunca do request), migrations reversíveis, **migrations novas** (X17 do M0 não se repete). Prefixo `2026_11_28_0000NN_`.

### 2.1 `public_bodies` — `..._000001_create_public_bodies_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid` | bigIncrements, uuid unique | |
| `company_id` | foreignId → `companies` `cascadeOnDelete` | mesmo padrão de `roles` (X2 do M0) |
| `name` | string(190) | nome do órgão |
| `buying_unit` | string(190) | unidade compradora |
| `uasg` | char(6) | só dígitos |
| timestamps | | |

Índices: `unique(company_id, uasg)`, `index(company_id, name)`.

### 2.2 `segments` — `..._000002`

`id`, `uuid`, `company_id` (cascade), `name` string(80), timestamps. Índice `unique(company_id, name)`.

### 2.3 `products` — `..._000003`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | como acima |
| `segment_id` | foreignId → `segments` **`restrictOnDelete`** | backstop da regra 2.9 |
| `name` | string(190) | único por empresa |
| `type` | string(10) | enum `ProductType`: `product`, `service` |
| `unit` | string(30) nullable | "Galão", "Pacote", "Serviço" — **não está na SPEC 4; está no protótipo** (P2) |
| `description` | text nullable | termo de referência — descrição (máx. 5.000) |
| `specification` | text nullable | termo de referência — especificação (máx. 20.000) |
| timestamps | | |

Índices: `unique(company_id, name)`, `index(company_id, segment_id, name)`, `index(company_id, type)`.

### 2.4 `suppliers` — `..._000004`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | |
| `name` | string(120) | nome fantasia |
| `legal_name` | string(190) | razão social |
| `cnpj` | char(14) | sem máscara, maiúsculo (mutator com `App\Support\Cnpj::normalize`, igual a `Company`) |
| timestamps | | |

Índices: `unique(company_id, cnpj)`, `index(company_id, name)`.

### 2.5 `supplier_contacts` — `..._000005`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | `company_id` = do fornecedor (SPEC 4; mantém a trait e o teste de arquitetura) |
| `supplier_id` | foreignId → `suppliers` `cascadeOnDelete` | |
| `name` | string(120) | |
| `phone` | string(20) nullable | gravado como digitado (trim) |
| `mobile` | string(20) nullable | celular/WhatsApp |
| `email` | string(190) nullable | minúsculas |
| `is_primary` | boolean default false | |
| timestamps | | |

Índice `index(supplier_id, is_primary)`.

### 2.6 `product_supplier` — `..._000006`

`product_id` → `products` cascade, `supplier_id` → `suppliers` cascade, timestamps; `primary(product_id, supplier_id)`, `index(supplier_id)`. Sem model próprio, sem `company_id` (filha de dois pais já isolados; mesmo raciocínio do X3 do M0). **A mesma empresa nos dois lados é garantida na escrita** (2.8) e testada.

### 2.7 `documents` — `..._000007`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | |
| `tender_id` | unsignedBigInteger nullable, **sem FK** no M1 | nulo = documento geral; FK no M2. Fora do `$fillable`. |
| `type` | string(20) | enum `DocumentType` (abaixo) |
| `name` | string(190) | "CND Federal (Receita/PGFN)" |
| `path` | string(255) | `companies/{company_uuid}/documents/{uuid4}.pdf` — nunca vem do request; fora do `$fillable` |
| `original_name` | string(190) | nome do arquivo enviado, saneado (só exibição e nome do download) — **coluna nova** (P2) |
| `size` | unsignedInteger | bytes — **coluna nova** (P2) |
| `valid_until` | date nullable | nulo = "Indeterminada" |
| timestamps | | |

Índices: `index(company_id, tender_id, valid_until)`, `index(company_id, type)`.

`DocumentType`: `tax_certificate` (Certidão fiscal/trabalhista), `legal` (Contrato social e atos), `financial` (Balanço e demonstrações), `technical` (Atestado de capacidade técnica), `license` (Alvará/licença), `other` (Outro). Rótulos em `lang/pt_BR/documents.php`.

`DocumentStatus` (calculado, não gravado): `expired` se `valid_until < hoje`; `expiring` se `hoje ≤ valid_until ≤ hoje + dias de alerta`; `valid` caso contrário ou `valid_until` nulo. **"Hoje" no fuso da empresa** (`Company::timezone()`, D7 do M0). Escopos `expired()`, `expiring()`, `valid()` no model para filtro e contador.

**Dias de alerta:** `Company::SETTINGS_KEYS` ganha `document_alert_days` (inteiro 1–365, validado em `updateSettings()`), método `Company::documentAlertDays()` com padrão `config('ehda.document_alert_days', 30)`. Sem tela no M1 (M6). Texto da tela: "O alerta aparece :days dias antes do vencimento." (não "é enviado" — P1).

### 2.8 Models

| Model | Traits / interfaces | Relações e métodos |
|---|---|---|
| `PublicBody` | `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion` | `scopeFilter(array)` (q) |
| `Segment` | idem | `products(): HasMany`; `deletionBlockers()` → produtos |
| `Product` | idem | `segment(): BelongsTo`, `suppliers(): BelongsToMany` (`withTimestamps`), cast `type` → `ProductType`; `scopeFilter(array)` (q, segment, type) |
| `Supplier` | idem | `contacts(): HasMany` (ordem: principal, nome), `primaryContact(): HasOne` (`ofMany`/`where is_primary`), `products(): BelongsToMany`; mutator CNPJ; `formattedCnpj()`; `segments()` **derivado** dos produtos vinculados (distintos, ordenados) — sem tabela própria (P3); `scopeFilter(array)` (q, segment, product) |
| `SupplierContact` | `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable` (campos `phone`, `mobile`, `email` **redigidos**: só o nome do campo vai para a auditoria — LGPD) | `supplier(): BelongsTo` |
| `Document` | `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion` | casts `type`, `valid_until` (date); `scopeGeneral()` (`whereNull tender_id`); `status(Company)`; escopos de situação; `scopeFilter(array)` (q, status, type) |

Novos itens de apoio (todos pequenos):

- `App\Models\Concerns\Auditable` — eventos `created`/`updated`/`deleted` chamam `AuditLogger` com ação `{tabela}.{evento}`; em `updated`, `meta.changes = {campo: [antes, depois]}` sem `updated_at`; campos em `$auditRedacted` (contatos) e textos longos (`description`, `specification`) registram só `"changed"`. Pivot (`sync`) não dispara evento: o serviço audita `products.suppliers_synced` / `suppliers.products_synced` com `attached`/`detached` (UUIDs).
- `App\Models\Contracts\GuardsDeletion` — `deletionBlockers(): list<string>` (mensagens traduzidas).
- `App\Services\DeletionGuard::delete(Model)` — em transação, trava a linha (`lockForUpdate`), consulta `deletionBlockers()`; se houver, lança `DeletionBlockedException` (mapeada em `bootstrap/app.php` para voltar à página com erro, HTTP 409 em JSON); senão apaga. Controllers não usam `DB` (teste de arquitetura do M0), por isso o serviço.
- `App\Support\Search::like(string)` — escapa `\`, `%`, `_` para `LIKE` com binding.
- `App\Support\CsvExporter` — `streamDownload`, BOM UTF-8, separador `;`, `lazy(500)`, **neutraliza fórmula** (célula que começa com `=`, `+`, `-`, `@`, tab ou CR recebe `'` na frente; vale também depois de espaços iniciais).
- `App\Rules\PdfFile` — arquivo válido, tamanho > 0 e ≤ `config('ehda.documents.max_kb', 10240)`, extensão `pdf`, MIME real por `finfo` = `application/pdf`, e os 5 primeiros bytes = `%PDF-`.
- `App\Services\Documents\DocumentStorage` — único ponto que toca arquivos (controllers não usam a facade `Storage` — teste de arquitetura):
  - `store(UploadedFile, Company)`: grava em `companies/{company->uuid}/documents/{Str::uuid()}.pdf` no disco `local` (privado, `serve => false`), devolve `path`, `original_name` (basename, sem caracteres de controle, ≤ 190, termina em `.pdf`) e `size`.
  - `replace(Document, UploadedFile)`: grava o novo, atualiza a linha em transação, apaga o antigo **depois do commit**; se a transação falhar, apaga o novo. Audita `documents.file_replaced` (nome/tamanho antigo e novo).
  - `delete(Document)`: via `DeletionGuard`; arquivo apagado depois do commit.
  - `download(Document)`: confere que `path` começa com `companies/{uuid da empresa do documento}/documents/` e que o arquivo existe (senão **404**, sem detalhe); resposta `attachment` com `Content-Type: application/pdf`, nome = `original_name` (fallback ASCII), `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff` (global). Audita `documents.downloaded`.
- `App\Services\Suppliers\SupplierService::save(Supplier, array)` — transação (trava o fornecedor em edição): grava dados, **sincroniza contatos** e produtos:
  - contato com `uuid` → atualiza (o `uuid` precisa ser de contato **deste** fornecedor — validado no Form Request e conferido de novo aqui); sem `uuid` → cria; contato ausente do envio → apaga (M3: bloqueio se usado em orçamento, 2.9);
  - principal: `primary_contact` (índice no envio); com contatos e sem índice válido → o primeiro vira principal; sem contatos → nenhum. Resultado sempre: 0 contatos ⇒ 0 principais; ≥ 1 ⇒ exatamente 1;
  - produtos: `product_uuids[]` resolvidos com o escopo da empresa (`Product::query()->whereIn('uuid', …)`); quantidade resolvida ≠ quantidade enviada ⇒ `ValidationException` (nunca vincula de outra empresa).
- `App\Services\Products\ProductService::save(Product, array)` — transação; grava e sincroniza `supplier_uuids[]` com a mesma regra.

### 2.9 Exclusão segura (regra do módulo)

Exclusão é **definitiva** (sem soft delete; P4), sempre pelo `DeletionGuard`, com confirmação (`x-confirm-form`) e auditoria. Registro com histórico nunca é apagado: o bloqueio mostra o motivo e o que fazer.

| Registro | Bloqueado quando | Efeito quando permitido | Entra em |
|---|---|---|---|
| Órgão público | tem qualquer edital ("Este órgão tem N editais.") | apaga | **feito no M2** (bloqueio + FK `restrictOnDelete` em `tenders.public_body_id`) |
| Segmento | tem qualquer produto ("Mova ou exclua os N produtos antes") | apaga | **M1** (+ FK `restrict`) |
| Produto | está em item de edital ("Usado em itens de N editais."), orçamento ou simulação | apaga os vínculos com fornecedores | M1 (vínculos); item de edital **feito no M2** (+ FK `restrict` em `tender_items.product_id`); orçamento/simulação no M3/M4 |
| Fornecedor | tem **qualquer** orçamento (aguardando ou respondido) ou compra | apaga contatos e vínculos | M1 (efeito); bloqueios no M3/M5 (P5) |
| Contato | é usado em algum orçamento | apaga; se era o principal e restam contatos, o mais antigo vira principal | M1 (efeito); bloqueio no M3 |
| Documento geral | está anexado a algum edital ("Anexado a N editais. Desvincule nos editais ou use Substituir.") | apaga a linha e o arquivo (depois do commit) | M1 (efeito); bloqueio **feito no M2** (+ FK `restrict` em `document_tender.document_id`) |
| Edital (M2) | algum item com resultado informado; nota de empenho (M5) | apaga itens, vínculos com gerais, documentos específicos e arquivos; gerais ficam | **feito no M2** (empenho no M5) |
| Documento específico (M2) | — (excluído pela aba do edital) | apaga linha e arquivo | **feito no M2** |

Cada módulo futuro **acrescenta** seu motivo em `deletionBlockers()` e a FK `restrictOnDelete` como rede de segurança; o plano de cada módulo deve citar esta tabela.

### 2.10 Factories e seed

- Factories: `PublicBodyFactory` (UASG de 6 dígitos), `SegmentFactory`, `ProductFactory` (estado `service()`), `SupplierFactory` (CNPJ válido gerado como no `CompanyFactory`; estado `alphanumericCnpj()`), `SupplierContactFactory` (estado `primary()`), `DocumentFactory` (estados `expired()`, `expiring()`, `indefinite()`; grava um PDF mínimo válido no disco fake/local).
- `DatabaseSeeder` (idempotente, só `local`/`testing`): empresa A com os dados do protótipo — 6 órgãos, 6 segmentos, ~10 produtos, 6 fornecedores (um sem contato principal — "Papel & Cia"), contatos e vínculos, 8 documentos gerais (1 vencido, 1 vencendo, 2 indeterminados) com PDF mínimo gerado. Empresa B: 2 de cada, **com nomes diferentes dos da A** (para o QA enxergar vazamento).

---

## 3. Rotas, controllers, Form Requests e policies

### 3.1 Arquivos de rotas

Um arquivo por módulo, carregados em `bootstrap/app.php` (`foreach (['admin', 'public-bodies', 'products', 'suppliers', 'documents'] …)`). Todos dentro de `Route::middleware(['auth', 'company'])`. Parâmetros por `{uuid}` (`getRouteKeyName`); o escopo global resolve o binding ⇒ registro de outra empresa = **404** antes de qualquer policy. Toda rota tem `->can(...)` (middleware) **e** o controller chama `$this->authorize(...)` com o model (ordem 404 → 403 da `CompanyScopedPolicy`).

| Método | URI | Nome | Autorização |
|---|---|---|---|
| GET | `/public-bodies` | `public-bodies.index` | `viewAny` |
| GET | `/public-bodies/export` | `public-bodies.export` | `export` · `throttle:10,1` |
| GET | `/public-bodies/create` | `public-bodies.create` | `create` |
| POST | `/public-bodies` | `public-bodies.store` | `create` |
| GET | `/public-bodies/{publicBody}/edit` | `public-bodies.edit` | `view` (form somente leitura sem `update`) |
| PUT | `/public-bodies/{publicBody}` | `public-bodies.update` | `update` |
| DELETE | `/public-bodies/{publicBody}` | `public-bodies.destroy` | `delete` |
| GET | `/products` | `products.index` | `viewAny` (`?segment=uuid&type=&q=`) |
| GET | `/products/export` | `products.export` | `export` · throttle |
| GET | `/products/create` · POST `/products` | `products.create` · `products.store` | `create` |
| GET | `/products/{product}/edit` | `products.edit` | `view` |
| PUT · DELETE | `/products/{product}` | `products.update` · `products.destroy` | `update` · `delete` |
| GET | `/segments/create` · POST `/segments` | `segments.create` · `segments.store` | `SegmentPolicy@create` (módulo `products`) |
| GET | `/segments/{segment}/edit` | `segments.edit` | `view` |
| PUT · DELETE | `/segments/{segment}` | `segments.update` · `segments.destroy` | `update` · `delete` |
| GET | `/suppliers` | `suppliers.index` | `viewAny` (`?q=&segment=&product=`) |
| GET | `/suppliers/export` | `suppliers.export` | `export` · throttle |
| GET | `/suppliers/create` · POST `/suppliers` | `suppliers.create` · `suppliers.store` | `create` |
| GET | `/suppliers/{supplier}` | `suppliers.show` | `view` (tela FornecedorDetalhe; campos desabilitados sem `update`) |
| PUT · DELETE | `/suppliers/{supplier}` | `suppliers.update` · `suppliers.destroy` | `update` · `delete` |
| GET | `/documents` | `documents.index` | `viewAny` (`?q=&status=&type=`) |
| GET | `/documents/export` | `documents.export` | `export` · throttle |
| GET | `/documents/create` · POST `/documents` | `documents.create` · `documents.store` | `create` |
| GET | `/documents/{document}/edit` | `documents.edit` | `view` |
| PUT · DELETE | `/documents/{document}` | `documents.update` · `documents.destroy` | `update` · `delete` |
| GET | `/documents/{document}/download` | `documents.download` | `DocumentPolicy@download` = `view` · `throttle:60,1` |

Observações:
- `/export` e `/create` registrados **antes** das rotas com parâmetro.
- `Document::resolveRouteBinding` só resolve documentos gerais no M1 (`whereNull('tender_id')`).
- Nenhuma rota fora de `auth`. Nenhuma URL assinada no M1 (o download é autenticado). O teste de arquitetura da seção 5.2 garante que a primeira rota sem login (M3+) venha com `signed` + `forCompany()`.
- Contatos não têm rota própria: são editados no formulário do fornecedor (permissão `suppliers.update`; criar fornecedor com contatos = `suppliers.create`).
- Vincular produto ↔ fornecedor: pela tela do produto exige `products.update`; pela tela do fornecedor exige `suppliers.update`. Nenhuma das duas exige permissão no outro módulo além de **Ver** para listar as opções (sem `view` no outro módulo, o seletor não aparece e o campo é ignorado/rejeitado).

### 3.2 Controllers

`PublicBodyController`, `SegmentController`, `ProductController`, `SupplierController`, `DocumentController` (resource, sem `show` exceto fornecedor) + método `export`; `DocumentController@download`. Finos: autorizam, validam via Form Request, chamam o serviço, redirecionam com `flash`. Listas: `Model::query()->filter($request->validated())->orderBy(...)->paginate(20)->withQueryString()`. **O export usa o mesmo `filter()`** da lista.

Contador de documentos no menu: `config/ehda.php` → item `documents.index` ganha `'badge' => 'documents.alerts'`; `App\Support\Navigation` resolve chaves de badge por um mapa simples (`NavigationBadges`, 1 consulta `count` de vencidos + vencendo, só se o usuário tem `documents.view`; `null` quando 0).

### 3.3 Form Requests (todos com `authorize()` = `true`; a autorização fica na rota/controller)

| Request | Regras |
|---|---|
| `PublicBodyIndexRequest` (e equivalentes por lista) | `q` nullable string max 100; filtros `segment`/`product` = uuid nullable; `type` in enum; `status` in enum; `page` integer. Valor de filtro de **outra empresa** não dá erro nem vaza: simplesmente não encontra nada. |
| `StorePublicBodyRequest` / `Update…` | `name` required max 190; `buying_unit` required max 190; `uasg` required `regex:/^\d{6}$/` (msg "A UASG deve ter 6 dígitos."), `Rule::unique('public_bodies','uasg')->where('company_id', user.company_id)->ignore(…)` |
| `SegmentRequest` | `name` required max 80, trim, unique por empresa |
| `ProductRequest` | `name` required max 190 unique por empresa; `type` required `Rule::enum(ProductType)`; `segment` required uuid `Rule::exists('segments','uuid')->where('company_id', …)`; `unit` nullable max 30; `description` nullable max 5000; `specification` nullable max 20000; `supplier_uuids` array max 100; `.*` uuid distinct exists **na empresa** |
| `SupplierRequest` | `prepareForValidation`: normaliza CNPJ e e-mails. `name` required max 120; `legal_name` required max 190; `cnpj` required `new Cnpj` + unique por empresa; `contacts` array max 20; `contacts.*.uuid` `prohibited` na criação, na edição nullable uuid distinct `exists` em `supplier_contacts` **com `supplier_id` deste fornecedor**; `contacts.*.name` required max 120; `phone`/`mobile` nullable max 20 `regex:/^[0-9()+\-\s]+$/`; `email` nullable `email:rfc` max 190; cada contato precisa de ao menos um entre telefone, celular e e-mail ("Informe ao menos um meio de contato."); `primary_contact` nullable integer min 0 menor que o nº de contatos; `product_uuids` array max 200, exists na empresa |
| `DocumentRequest` | `name` required max 190; `type` required enum; `valid_until` nullable `date_format:Y-m-d` `after_or_equal:2000-01-01` `before:2100-01-01`; `file`: required no store, nullable no update, `file`, `extensions:pdf`, `mimetypes:application/pdf`, `max:10240`, `new PdfFile` |

Mensagens e atributos em `lang/pt_BR/validation.php` (`uasg`, `buying_unit`, `legal_name`, `valid_until`, `file`…).

### 3.4 Policies

`PublicBodyPolicy` (`Module::PublicBodies`), `SegmentPolicy` e `ProductPolicy` (`Module::Products`), `SupplierPolicy` (`Module::Suppliers`), `DocumentPolicy` (`Module::Documents`, + `download()` = `view()`). Todas `extends CompanyScopedPolicy`, só implementam `module()` — já cobertas pelo teste de arquitetura do M0. Descoberta automática por nome.

### 3.5 Auditoria

Ações: `public_bodies.{created,updated,deleted,exported}`, `segments.{created,updated,deleted}`, `products.{created,updated,deleted,exported,suppliers_synced}`, `suppliers.{created,updated,deleted,exported,products_synced}`, `supplier_contacts.{created,updated,deleted}`, `documents.{created,updated,deleted,exported,file_replaced,downloaded}`, `*.delete_blocked` (meta: motivos). Export: `meta.filters` e `meta.rows`. Nunca conteúdo do PDF, telefone ou e-mail em claro.

---

## 4. Telas (protótipo `design/canvas/` + `Resp*`) e responsividade

Comum: `<x-layouts.app>` + `<x-page-header>`; botões de ação só com `@canModule(módulo, ação)` (apresentação; o servidor decide). Paginação extraída de `admin/pagination.blade.php` para `components/pagination.blade.php`. Estado vazio com chamada para "Novo …" (se pode criar). Formulários em **página própria** (no celular o protótipo já é tela cheia; no desktop substitui o modal — P6). Erro de exclusão bloqueada aparece em `x-flash`. Breakpoints do ADR-0009: celular < 600, tablet 600–1023, desktop ≥ 1024.

| Tela | Protótipo | Conteúdo | 390 px | 768 px | 1440 px |
|---|---|---|---|---|---|
| Órgãos — lista | `Orgaos`, `Resp11Orgaos` | Busca; colunas Órgão, Unidade compradora, UASG; ações Editar/Excluir; "N órgãos"; Exportar | cards (nome, unidade, UASG, ações) | tabela | tabela |
| Órgão — form | `Orgaos` (modal "Novo órgão público") | Nome*, Unidade compradora*, UASG* + texto de ajuda "cadastre uma linha por UASG" | 1 coluna, botões fixos no rodapé | 2 colunas | card centralizado, 2 colunas |
| Produtos e segmentos | `Produtos`, `Resp14Produtos` | Coluna de segmentos com contagem ("Todos os segmentos 48") + editar/excluir segmento; busca; filtro Tipo; colunas Nome, Tipo, Unidade, Fornec. (nº), Fornecedores (2 nomes + "+N"); "N itens em {segmento}"; Novo segmento, Novo produto/serviço, Exportar | segmentos em pílulas roláveis; produtos em cards | segmentos em pílulas; tabela | coluna lateral + tabela |
| Produto — form | `Produtos` (painel "Editar produto/serviço") | Nome*, Tipo* (Produto/Serviço), Segmento*, Unidade; "Termo de referência" (Descrição, Especificação); "Fornecedores que oferecem" (chips removíveis + "Vincular fornecedor": `<select multiple>` pesquisável simples em Alpine, só fornecedores da empresa) | 1 coluna, tela cheia | 2 colunas (textos em largura total) | idem |
| Segmento — form | — | Nome* | 1 coluna | — | — |
| Fornecedores — lista | `Fornecedores`, `Resp12Fornecedores` | Busca (nome, razão social, CNPJ com ou sem máscara); filtros Segmento e Produto ofertado; colunas Fornecedor (nome + razão social), CNPJ formatado, Segmentos (chips), Contato principal (nome + telefone/celular, ou "Sem contato principal"); Exportar, Novo fornecedor | cards com todos os campos | cards | tabela |
| Fornecedor — cadastro/detalhe | `FornecedorDetalhe`, `Resp13FornecedorDetalhe` | "Dados da empresa" (Nome fantasia*, CNPJ*, Razão social*); "Contatos (N)" com linhas Alpine adicionar/remover, rádio "Principal"/"Tornar principal", texto de ajuda do protótipo; "Segmentos e produtos ofertados (N)": segmentos (somente leitura, derivados) + tabela Produto/Segmento/Tipo com remover + "Vincular produto"; Salvar alterações; Excluir | contatos em 1 coluna; produtos em cards; **Salvar fixo no rodapé** | contatos em 2 colunas | 2 colunas |
| Documentações | `Documentacoes`, `Resp20Documentacoes` | Texto "O alerta aparece :days dias antes do vencimento."; aba única "Gerais da empresa (N)" (aba de editais no M2); alerta "X documento(s) vencido(s) e Y vencendo." (só se > 0); busca; filtros Situação (Todas, Válido, Vencendo (N dias), Vencido) e Tipo; colunas Documento (+ tipo), Arquivo (link de download), Validade ("Indeterminada"), Situação (selo: "Vencido", "Vence em N dias", "Válido"); ações Substituir/Editar/Excluir; Novo documento, Exportar | cards; filtros em pílulas | cards | tabela |
| Documento — form | — (derivado da lista) | Nome*, Tipo*, Validade (date; vazio = indeterminada), Arquivo PDF* (até 10 MB; na edição: arquivo atual + "Substituir arquivo") | 1 coluna | 2 colunas | idem |

Selos de situação usam tokens de status (`danger`/`warning`/`success`), nunca `brand` (D10 do M0). Datas no formato `d/m/Y`; CNPJ sempre com `formattedCnpj()`. Nenhum hexadecimal nas views (`DesignTokensTest`). Alvos ≥ 44 px abaixo de 1024; nenhuma rolagem horizontal; nenhuma informação da tabela some no card.

---

## 5. Testes obrigatórios (Pest)

Padrão do M0: registros de outras empresas criados **antes** do `actingAs`; helpers `memberFor`, `companyAdminFor`, `platformAdmin`, `roleOf`. `Storage::fake('local')` nos testes de documento.

### 5.1 Isolamento A × B — `tests/Feature/Tenancy/CadastrosIsolationTest.php`

1. **Inventário de rotas:** dataset com **todas** as rotas `public-bodies.*`, `segments.*`, `products.*`, `suppliers.*`, `documents.*`; um teste falha se aparecer rota com esses prefixos fora do dataset (rota nova sem teste não passa).
2. Admin da empresa A em cada rota com parâmetro usando o UUID de um registro da B → **404** (GET/PUT/DELETE e download); registro e arquivo da B intactos.
3. Listas e exports da A não contêm nomes/CNPJs/UASGs da B (com busca e filtros, inclusive filtro com UUID de segmento/produto da B → lista vazia, sem erro 500).
4. Formulários da A com UUIDs da B em `segment`, `supplier_uuids[]`, `product_uuids[]`, `contacts[*][uuid]` → erro de validação; nenhum vínculo entre empresas no banco (`product_supplier` só com pares da mesma empresa).
5. `company_id` enviado no corpo é ignorado (registro criado na empresa do usuário).
6. Mesma UASG e mesmo CNPJ podem existir nas empresas A e B; duplicado dentro da mesma empresa → erro.
7. Admin da plataforma → **404** em todas as rotas do inventário.
8. Arquivo salvo em `companies/{uuid da A}/documents/` com nome UUID; nada em `storage/app/public` nem em `public/`.
9. `DocumentStorage::download` recusa (404) documento cujo `path` foi adulterado para outra empresa ou com `..`.

### 5.2 Arquitetura — `tests/Arch/ArchitectureTest.php` (acréscimos)

1. **S-07/SEC-03:** toda rota registrada **sem** o middleware `auth` cujo parâmetro (`signatureParameters`) seja model com `BelongsToCompany` precisa ter `signed` (hoje passa sem nenhuma rota assim; o teste prova que detecta, com rota de fixture).
2. Toda rota nomeada `public-bodies.*`, `segments.*`, `products.*`, `suppliers.*`, `documents.*` tem `auth`, `company` e um middleware `can:`.
3. `App\Http\Controllers` não usa a facade `Storage` (arquivos só pelo `DocumentStorage`).
4. Models do M1 que têm rota `destroy` implementam `GuardsDeletion`.

### 5.3 Permissões por ação — `tests/Feature/Permissions/CadastrosPermissionTest.php`

Dataset módulo × ação × rota, com perfil sem permissões + `PermissionManager` concedendo só o necessário:
- sem `view` → 403 na lista/edit/download e item fora do menu; com só `view` → 200 na lista e 403 em create/store/update/destroy/export;
- cada ação liberada sozinha (+ Ver implícito) → a rota correspondente passa;
- ajuste individual `deny` sobre perfil que permite → 403; `allow` sobre perfil que nega → passa;
- Operador padrão: cria e edita, mas 403 em excluir e exportar (presets do `DefaultRoles`);
- botões "Novo", "Excluir", "Exportar" e "Substituir" ausentes no HTML sem a ação; fornecedor sem `update` mostra campos desabilitados e sem botão salvar;
- segmentos usam o módulo `products`; contatos usam `suppliers.update`;
- vínculo pela tela do produto sem `products.update` → 403, mesmo com `suppliers.update` (e vice-versa).

### 5.4 Funcionais e validação (um arquivo por cadastro)

- **Órgãos:** CRUD; UASG com 5/7 dígitos ou letras → erro; UASG duplicada na empresa → erro; busca por nome, unidade e UASG; paginação 20 com query string preservada.
- **Segmentos/Produtos:** CRUD; nome único por empresa; segmento com produtos não é excluído (mensagem com a contagem) e auditoria `segments.delete_blocked`; tipo inválido → erro; filtro por segmento e tipo; contagem por segmento; excluir produto remove vínculos e mantém fornecedores; textos longos acima do limite → erro.
- **Fornecedores/contatos:** CNPJ com máscara, sem máscara e **alfanumérico** aceito e gravado normalizado; DV errado → erro; duplicado na empresa → erro; busca por CNPJ com máscara; 0 contatos ⇒ 0 principal; 3 contatos sem `primary_contact` ⇒ o primeiro é principal; trocar o principal deixa exatamente 1; remover o principal promove o mais antigo; contato sem telefone, celular e e-mail → erro; `contacts.*.uuid` de **outro fornecedor da mesma empresa** → erro; mais de 20 contatos → erro; filtro por segmento (derivado dos produtos) e por produto; excluir fornecedor apaga contatos e vínculos.
- **Documentos:** upload válido; validade nula = "Indeterminada"/válido; situação **vencido / vence em N dias / válido** na fronteira (hoje, hoje + dias de alerta, + 1) com `travel` e **fuso da empresa** (23h30 em São Paulo = dia seguinte em UTC); `document_alert_days` = 15 muda a classificação; padrão 30 quando ausente; `updateSettings` rejeita 0 e 366; contador do menu = vencidos + vencendo (some quando 0 ou sem `documents.view`); substituir arquivo troca o caminho, apaga o antigo e audita; edição sem arquivo mantém o atual; excluir apaga linha e arquivo; download devolve `application/pdf`, `attachment`, `no-store`, nome original.

### 5.5 Segurança de upload — `tests/Feature/Documents/DocumentUploadSecurityTest.php`

Todos → 422, nada gravado no disco nem no banco:
- arquivo PHP/HTML renomeado para `.pdf` (finfo ≠ PDF);
- arquivo com cabeçalho `%PDF-` mas extensão `.php` / `.pdf.php`;
- `.pdf` com MIME do cliente `application/pdf` e conteúdo de texto (MIME falso);
- tamanho 10 MB + 1 KB; arquivo vazio;
- `original_name` com `../../`, barra invertida, caracteres de controle e 300 caracteres → gravado saneado; o caminho real nunca usa o nome do cliente;
- campos `path`, `tender_id`, `company_id`, `size` enviados no corpo são ignorados.

### 5.6 Exportação CSV — `tests/Feature/Export/CadastrosCsvExportTest.php`

- Para órgãos, produtos, fornecedores e documentos: `Content-Type: text/csv; charset=UTF-8`, `attachment`, BOM, `;`, cabeçalho em pt-BR, respeita os mesmos filtros da lista, só registros da empresa, audita `*.exported` com `rows`.
- **CSV injection:** nomes `=HYPERLINK(...)`, `+1+1`, `-2`, `@SUM(A1)`, `\t=1`, `  =1` saem prefixados com `'`; texto com `;`, aspas e quebra de linha sai corretamente escapado.
- Sem `export` → 403; com `export` e sem `view` não acontece (Ver implícito).
- Colunas — Órgãos: Órgão; Unidade compradora; UASG. Produtos: Nome; Tipo; Segmento; Unidade; Fornecedores; Descrição; Especificação. Fornecedores: Nome fantasia; Razão social; CNPJ; Segmentos; Contato principal; Telefone; Celular/WhatsApp; E-mail; Produtos vinculados. Documentos: Documento; Tipo; Arquivo; Validade; Situação.

### 5.7 Auditoria — `tests/Feature/Audit/CadastrosAuditTest.php`

Criar/editar/excluir de cada cadastro gera a linha certa com `company_id`, `user_id`, `subject` e `changes`; contato registra só os **nomes** dos campos de telefone/e-mail; nenhum `meta` contém conteúdo do arquivo; sincronização de vínculos registra `attached`/`detached`.

### 5.8 Unitários

`CsvExporter` (neutralização e escape), `DocumentStatus` (fronteiras), `Search::like` (escape de `%`/`_`), `PdfFile`.

### 5.9 Seed e navegação

`DatabaseSeederTest` estendido (contagens das duas empresas, idempotente, PDFs gerados no caminho da empresa); `NavigationTest`/`MenuVisibilityTest`: os quatro itens acendem com a rota e com `view`; contador de documentos.

---

## 6. Critérios de aceite (verificáveis)

| # | Critério | Como verificar |
|---|---|---|
| A1 | Suíte verde | `php artisan test` (sem `skip`), `npx vitest run`, `vendor/bin/pint --test` |
| A2 | Migrations reversíveis | `migrate:fresh --seed` → `migrate:rollback --step=7` → `migrate` sem erro (SQLite aqui; MySQL no `hostinger-dev`) |
| A3 | Isolamento | `CadastrosIsolationTest` verde com inventário de rotas completo; logado como `a1`, nenhuma página/CSV mostra dado da empresa B; UUID da B na URL → página 404 |
| A4 | Permissões | `CadastrosPermissionTest` verde; logado como `a2` (Operador): cria e edita, não vê "Excluir"/"Exportar" e recebe 403 ao forçar as rotas |
| A5 | UASG | órgão com UASG `12345` é recusado com "A UASG deve ter 6 dígitos."; UASG repetida na mesma empresa é recusada; a mesma UASG na empresa B é aceita |
| A6 | Contato principal | em qualquer fornecedor com contatos, `select count(*) from supplier_contacts where supplier_id = ? and is_primary = 1` = 1; sem contatos = 0 |
| A7 | CNPJ | aceita `12.ABC.345/01DE-35` (alfanumérico válido) e o numérico; recusa DV errado; lista mostra mascarado |
| A8 | Exclusão segura | segmento com produtos não é excluído (mensagem com a contagem, linha `segments.delete_blocked`); tabela 2.9 citada no código (`deletionBlockers`) |
| A9 | Upload | só PDF real ≤ 10 MB entra (testes 5.5); arquivo fica em `storage/app/private/companies/{uuid}/documents/{uuid}.pdf`; `curl` sem sessão em `/documents/{uuid}/download` → redireciona ao login; `/storage/...` não serve nada |
| A10 | Download | logado, o PDF baixa com nome original, `Content-Disposition: attachment`, `Cache-Control: no-store`; documento da B → 404 |
| A11 | Vencimento | seed: lista mostra 1 "Vencido", 1 "Vence em N dias"; menu mostra contador 2; filtro Situação funciona; com `document_alert_days = 15` via tinker a classificação muda |
| A12 | CSV | export abre no Excel/LibreOffice pt-BR com acentos e colunas certas; célula `=1+1` aparece como texto; export respeita filtro; linha `*.exported` |
| A13 | Auditoria | toda escrita do M1 gera linha em `audit_logs`; sem telefone/e-mail/conteúdo de arquivo em `meta` |
| A14 | Arquitetura | teste "rota sem login com model de empresa exige `signed`" verde e provado com fixture; controllers sem `Storage`/`DB` |
| A15 | Responsivo | QA nas cinco telas + formulários em **390, 768, 1440 px** contra `design/canvas` e `Resp11–14, 20`: tabelas viram cards sem perder campo, segmentos/filtros em pílulas, Salvar fixo no rodapé do fornecedor no celular, alvos ≥ 44 px, sem rolagem horizontal, sem requisição externa, sem violação de CSP |
| A16 | Tradução | todas as telas em pt-BR; `TranslationKeysTest` verde |
| A17 | Dependências | nenhum pacote novo; `composer audit` e `npm audit --audit-level=high` limpos |

---

## 7. Decisões deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | Contatos sincronizados no formulário do fornecedor (sem rotas próprias) | É assim no protótipo ("Salvar alterações" único); menos rotas para isolar. UUID de contato validado contra o próprio fornecedor. |
| D2 | Regra do principal: 0 contatos ⇒ 0; ≥ 1 ⇒ exatamente 1 (primeiro por padrão; ao remover o principal, o mais antigo assume) | ADR-0005 + lista "Sem contato principal" do protótipo só quando não há contato. Garantido no serviço, em transação com trava. |
| D3 | `product_supplier` sem `company_id`; mesma empresa garantida na escrita e testada | SPEC 4; pivot sem URL (X3 do M0). |
| D4 | Exclusão definitiva com bloqueios (`GuardsDeletion` + FK `restrict`), sem soft delete | Simples, sem conflito com `unique(company_id, cnpj/uasg)`; histórico protegido pelo bloqueio. |
| D5 | Download sempre `attachment`, autenticado, sem URL assinada | Nenhuma necessidade de link sem login no M1; `attachment` + `nosniff` evitam PDF/HTML poliglota renderizado na origem. |
| D6 | `document_alert_days` lido no M1 (padrão 30), editado no M6 | ADR-0013 aceito; a tela de Configurações é do M6. |
| D7 | Situação do documento calculada no fuso da empresa, não gravada | Nada a sincronizar; sem job no M1. |
| D8 | Segmentos do fornecedor derivados dos produtos vinculados | Evita tabela não prevista na SPEC; filtro por segmento continua funcionando. |
| D9 | Limite de upload 10 MB (`config('ehda.documents.max_kb')`) | Certidões e balanços cabem; conferir `upload_max_filesize`/`post_max_size` ≥ 12M no Hostinger. |
| D10 | CSV com `;`, BOM e neutralização de fórmula | Excel pt-BR e OWASP (CSV injection). |
| D11 | Export e download com throttle | Mitiga raspagem/abuso; volumes do Hostinger. |

## 8. Pontos para o diretor de TI

| # | Pergunta | Padrão proposto se não houver resposta |
|---|---|---|
| P1 | O protótipo diz que o alerta de vencimento "é **enviado** 30 dias antes". No M1 o alerta é só na tela (selo, faixa e contador no menu). E-mail fica para o M6? | Sim, M6; texto da tela muda para "aparece". |
| P2 | Colunas fora da SPEC 4: `products.unit` (está no protótipo), `documents.original_name` e `documents.size`; valores do enum `DocumentType`. Atualizar a SPEC? | Sim, o diretor atualiza a SPEC 4 ao aceitar o plano. |
| P3 | "Segmentos atendidos" do fornecedor derivados dos produtos (chips não removíveis), em vez de uma tabela `supplier_segment`. | Derivado (D8). |
| P4 | Exclusão definitiva com bloqueio por histórico (sem lixeira/soft delete). | D4. |
| P5 | Fornecedor: bloquear exclusão com **qualquer** orçamento (aguardando ou respondido) e compra — não só "futuros". | Qualquer orçamento ou compra (histórico preservado). |
| P6 | Formulários em página própria também no desktop (o protótipo usa modal/painel). | Página própria (menos JS, validação do servidor simples). |
| P7 | Limite de 10 MB por PDF. | 10 MB. |

## Respostas do diretor de TI (27/11/2026)

| # | Resposta |
|---|---|
| P1 | Aprovado: aviso de vencimento por e-mail fica para o **M6**; no M1 só na tela (contador no menu e destaque na lista). |
| P2 | Aprovado: `products.unit`, `documents.original_name`, `documents.size` e a lista de tipos de documento. SPEC atualizada pelo diretor. |
| P3 | Aprovado: segmentos do fornecedor derivados dos produtos vinculados (sem tabela própria). |
| P4 | Aprovado: sem lixeira; exclusão definitiva com bloqueio quando há histórico. |
| P5 | Aprovado: fornecedor com qualquer orçamento (passado ou futuro) não pode ser excluído; pode ser desativado. |
| P6 | Aprovado: formulários em página própria no desktop (drawer do protótipo vira página), mantendo a responsividade. |
| P7 | Aprovado: limite de 10 MB por PDF. |

## Implementação (28/11/2026, agentes `dev-backend` + `dev-frontend`)

Situação: **implementado; achados de `qa` ([M01-qa.md](M01-qa.md)) e `seguranca` ([M01-seguranca.md](M01-seguranca.md)) corrigidos (seção abaixo); aguarda `revisor`** (ADR-0015). Commits locais (sem push), autor `ehda-dev`.

### O que foi feito

| Área | Entrega |
|---|---|
| Banco | 7 migrations novas `2026_11_28_000001..7` (`public_bodies`, `segments`, `products`, `suppliers`, `supplier_contacts`, `product_supplier`, `documents`), todas reversíveis; índices e FKs do plano (`products.segment_id` `restrictOnDelete`; `documents.tender_id` sem FK). |
| Models | `PublicBody`, `Segment`, `Product`, `Supplier`, `SupplierContact`, `Document` com `BelongsToCompany` + `HasPublicUuid` + `Auditable` (+ `GuardsDeletion` nos que têm `destroy`); escopos `filter()`; `Document::resolveRouteBinding` só gerais; situação calculada no fuso da empresa (`Company::today()`, `documentAlertDays()`, `document_alert_days` em `SETTINGS_KEYS`, 1–365, padrão 30). Enums `ProductType`, `DocumentType`, `DocumentStatus`. |
| Apoio | `Concerns\Auditable` (redação de telefone/e-mail, textos longos como `changed`), `Contracts\GuardsDeletion`, `DeletionGuard` (trava + `*.delete_blocked` + `DeletionBlockedException` → volta com erro / 409 JSON), `Support\Search`, `Support\CsvExporter` (BOM, `;`, `lazy(500)`, neutralização de fórmula), `Rules\PdfFile` (finfo + `%PDF-` + extensão + 0 < tamanho ≤ 10 MB), `Documents\DocumentStorage` (único ponto de arquivo: `create`, `store`, `replace` com remoção do antigo após o commit, `delete`, `download` com conferência de pasta da empresa, `attachment`, `no-store`), `SupplierService` (contatos + principal + produtos em transação), `ProductService`, `NavigationBadges` (contador de documentos vencidos + vencendo). |
| Rotas | `routes/public-bodies.php`, `products.php` (produtos + segmentos), `suppliers.php`, `documents.php` (34 rotas), carregadas em `bootstrap/app.php`; todas `auth` + `company` + `can:` na rota e `authorize()` no controller; `/export` com `throttle:10,1`, download com `throttle:60,1`. Policies `PublicBody`, `Segment`, `Product`, `Supplier`, `Document` (+ `download`). |
| Telas | Órgãos (lista + form), Produtos e serviços (segmentos em coluna lateral ≥ 1024 e pílulas abaixo; filtro de tipo; form com termo de referência e vínculo com fornecedores), Segmento (form), Fornecedores (lista com segmentos derivados e contato principal; cadastro/detalhe com contatos dinâmicos e produtos ofertados), Documentações (faixa de vencidos/vencendo, filtros Situação/Tipo, selos, download, Substituir, form com upload). Componentes novos: `pagination` (extraído do admin), `form/input|select|textarea`, `empty-state`, `list-footer`, `row-actions`, `form-actions` (fixo no rodapé < 1024). Alpine CSP: `linkPicker`, `contactList`. Menu: Órgãos, Fornecedores, Produtos e Documentações acesos, contador de documentos. Textos em `lang/pt_BR/{public_bodies,products,suppliers,documents}.php`. |
| Seed | `CadastrosSeeder` (chamado pelo `DatabaseSeeder`): empresa A com os dados do protótipo (6 órgãos, 6 segmentos, 11 produtos, 6 fornecedores — "Papel & Cia Atacado" sem contato —, 8 documentos com 1 vencido, 1 vencendo e 2 indeterminados, PDFs gerados na pasta da empresa); empresa B com 2 de cada e nomes diferentes. Idempotente, sem auditoria automática. |
| Testes | `Tenancy/CadastrosIsolationTest` (inventário de rotas, 404 em todas as rotas com parâmetro, admin da plataforma 404, listas e exports sem dados da B, UUIDs da B recusados, caminho adulterado → 404), `Architecture/RouteArchitectureTest` (S-07 provado com fixture, `auth`/`company`/`can:` em toda rota M1, `GuardsDeletion` em todo `destroy`), `Arch` (controllers sem `Storage`, traits dos models M1), `Permissions/CadastrosPermissionTest` (rota × ação), `Cadastros/*Test`, `Documents/DocumentUploadSecurityTest`, `Export/CadastrosCsvExportTest`, `Audit/CadastrosAuditTest`, `Unit/Support/CsvExporterTest`, seed estendido; Vitest para `linkPicker`/`contactList` e contrato Blade × Alpine em todas as views. |

### Desvios do plano (com motivo)

| # | Desvio | Motivo |
|---|---|---|
| Y1 | `suppliers.active` (boolean, padrão `true`) + caixa "Fornecedor ativo" na edição, selo "Inativo" na lista e coluna "Situação" no CSV de fornecedores. | Resposta P5 do diretor: "pode ser desativado". **A SPEC 4 ainda não tem a coluna** — o diretor precisa atualizá-la. |
| Y2 | Um Form Request por cadastro (`PublicBodyRequest`, `SegmentRequest`, `ProductRequest`, `SupplierRequest`, `DocumentRequest`) em vez de `Store…`/`Update…`; listas com base comum `Lists\ListRequest`. | As regras de criar e editar só diferem pelo `ignore` do `unique` e pelo `uuid` de contato; menos duplicação. |
| Y3 | `Search` escapa `%`, `_` e o próprio escape com `!` e `ESCAPE '!'` (não `\`). | No SQLite `\` não é escape padrão e no MySQL depende de `NO_BACKSLASH_ESCAPES`; `!` funciona igual nos dois. |
| Y4 | Vínculos e contatos só mudam quando o formulário traz a seção (`suppliers_sync`, `products_sync`, `contacts_sync` = 1). Sem "Ver" no outro módulo, `supplier_uuids`/`product_uuids` são **ignorados** (o plano permitia ignorar ou rejeitar). | Evita apagar vínculos/contatos quando o seletor não aparece (permissão, API) — um campo ausente não pode significar "remover tudo". |
| Y5 | Sem `primary_contact` no envio: continua o principal atual; se ele saiu, o contato **mais antigo** que continua; se todos são novos, o primeiro do envio. O principal é gravado numa passada (sem estado intermediário com dois principais). | D2 + teste "3 contatos sem `primary_contact` ⇒ o primeiro". O formulário sempre envia o rádio (o JS garante um marcado). |
| Y6 | Testes de arquitetura que leem rotas ficam em `tests/Feature/Architecture/RouteArchitectureTest.php`; os de classe continuam em `tests/Arch/ArchitectureTest.php`. | Ler rotas precisa da aplicação inicializada (o `Pest.php` só estende `TestCase` em `Feature`). |
| Y7 | `AuditLogger::withoutModelEvents()` para o seed; auditoria de criação grava `meta.attributes` (com os mesmos campos redigidos). | O seed não é ação de usuário; o plano não definia o `meta` de criação. |
| Y8 | Filtros "Segmento" e "Produto ofertado" da lista de fornecedores só aparecem com "Ver" em Produtos; os chips de segmentos aparecem sempre (são dado do fornecedor). Fornecedores e documentações viram cards também no tablet (`.rtable-wide`, como Resp12/Resp20); órgãos e produtos só no celular. | Não expor a lista de produtos a quem não pode vê-los; tabelas largas não cabem em 768 px sem perder informação. |
| Y9 | "Substituir" na lista abre o formulário do documento no campo de arquivo (`#file`), sem modal. | P6 (página própria) e menos JS. |
| Y10 | Ajustes em componentes/arquivos do M0: `page-header` usa `flex-auto` nas ações (quebram linha no celular em vez de cortar o texto); `tailwind.config.js` também lê `app/Enums` (classes de selo vindas do enum); `Controller` base com `AuthorizesRequests`; `admin/pagination` virou `components/pagination`. Testes do M0 adaptados sem enfraquecer: `NavigationTest` (itens do M1 agora visíveis), `TenancyRoutesQaTest` (lê também respostas em stream — passa a cobrir os CSV), seeds com `Storage::fake`. | Necessários para as telas do M1. |
| Y11 | `DocumentRequest` usa `nullable` em `valid_until` e `file` (edição); data vazia = "Indeterminada". Rótulo extra "Vence hoje" quando faltam 0 dias. | Texto do protótipo ("Vence em N dias") não cobre o dia do vencimento. |

### Resultado da verificação nesta sessão

- `php artisan test`: **554 testes, 4514 asserções, verde, nenhum `skip`** (M0 tinha 292); `vendor/bin/pint --test` limpo; `npx vitest run`: 9 testes verdes.
- `composer audit`: sem advisories; `npm audit --audit-level=high`: 0 vulnerabilidades; nenhum pacote novo.
- `npm run build` ok; `php artisan migrate:fresh --seed` → `migrate:rollback --step=7` → `migrate` ok (SQLite); `db:seed` de novo não duplica; `route:cache`/`config:cache`/`view:cache` ok.
- Chrome headless (Playwright, `php artisan serve`), logado como `a1` e `b1`: listas, formulários e detalhe das cinco telas em **390, 768 e 1440 px** sem rolagem horizontal, sem texto cortado, nenhum texto a < 16 px da borda, alvos ≥ 44 px abaixo de 1024, nenhuma requisição externa, nenhum erro/violação de CSP no console. Fluxos manuais: adicionar contato (rádio principal marcado sozinho), vincular/remover produto no fornecedor, vincular fornecedor no produto, exclusão de segmento bloqueada com mensagem, download com nome original.

### Pendências

| Item | Onde |
|---|---|
| SPEC 4: acrescentar `suppliers.active` (Y1). | Diretor |
| Em **MySQL**: `ESCAPE '!'`, `lockForUpdate` do `DeletionGuard`/`SupplierService`, FK `restrictOnDelete` de `products.segment_id`, comparação de `valid_until` (DATE) com `Y-m-d`, `migrate:rollback --step=7`. | `hostinger-dev` |
| `upload_max_filesize`/`post_max_size` ≥ 12M no Hostinger (D9). | Deploy |
| Bloqueios de exclusão por orçamento/simulação/compra (tabela 2.9). Os de edital e a FK de `documents.tender_id` foram feitos no M2. | M3–M5 |
| Aviso de vencimento por e-mail e tela de `document_alert_days` (P1). | M6 |
| Fluxo ADR-0015: `revisor`. | Próximo passo |

### Correções da revisão de QA e segurança (28/11/2026)

Os testes dos revisores (`tests/Feature/QA/M01*`, `tests/Feature/Security/M01SecurityReviewTest.php`) ficaram sem `skip` e viraram regressão; nenhum foi enfraquecido.

| Achado | Correção | Testes |
|---|---|---|
| QA1-01 / SEC1-01 | Regra do Y8 aplicada também à lista e aos CSV: a coluna "Fornecedores" (lista e CSV de produtos) só existe com "Ver" em Fornecedores — sem ela fica só a contagem "Fornec." e a relação nem é carregada; a coluna "Produtos vinculados" do CSV de fornecedores só existe com "Ver" em Produtos (os segmentos continuam — Y8). `SupplierIndexRequest` descarta `segment`/`product` sem "Ver" em Produtos (o export audita filtros vazios). **Regra para os próximos módulos:** coluna/dado de outro módulo depende do "Ver" daquele módulo. | `M01PermissionQaTest` (3), `SEC1-01` (2), `SupplierTest` |
| SEC1-02 | Limiter nomeado `document-uploads` (20/min por usuário, `ehda.rate_limits.uploads_per_minute`) em `documents.store` e `documents.update`. Cota por empresa `ehda.documents.company_quota_mb` (padrão 500 MB, `EHDA_DOCUMENTS_QUOTA_MB`), somando `documents.size` de todos os documentos da empresa (gerais e de editais); conferida no `DocumentStorage` antes de gravar (na substituição, o tamanho do arquivo antigo é descontado), com a mensagem "A empresa atingiu o limite de :quota MB para documentos…". A lista mostra "Espaço usado: X MB de Y MB". | `SEC1-02`, `DocumentTest` (cota, substituição dentro da cota, contador próprio de upload) |
| QA1-02 | Limiters nomeados por usuário com chaves próprias: `exports` (10/min) nas quatro exportações, `downloads` (60/min) no download, `document-uploads` (20/min). Valores em `config/ehda.php → rate_limits`. | `M01CsvQaTest` |
| SEC1-04 | `DocumentStorage::update()` grava dados **e** arquivo numa só transação, com `lockForUpdate` na linha; o caminho antigo é lido com a trava e apagado em `DB::afterCommit()`; se a transação falhar, o arquivo novo é apagado e nada muda (também resolve a observação de QA sobre `update()` + `replace()` em transações separadas). | `DocumentTest` ("updates data and file in one transaction…") |
| QA1-03 | Em ≥ 1024 px as ações da linha ficam lado a lado (`.cell-actions` com `nowrap` e largura do conteúdo) e as colunas Nome/Fornecedores têm largura mínima; selos não quebram. Linha em 1440 px: ~65 px (protótipo ~53 px; antes ~113 px). "+N" agora é um selo visível; os demais nomes ficam para leitor de tela (`sr-only`) e no `title`; abaixo de 1024 px (card) aparecem **todos** os nomes. | `ProductTest` |
| QA1-04 | `overflow-wrap:anywhere` nas células de `.rtable`, em `.page-title`, `.page-subtitle` e no caminho "Fornecedores / {nome}". Conferido no Chrome com nome de fornecedor de 115, razão social de 120, unidade compradora de 81 e nome de produto de 92 caracteres sem espaço: sem rolagem horizontal em 390/768/1440 (listas, detalhe do fornecedor, formulário do produto). | Chrome headless |
| QA1-05 | `./storage/framework/views/*.php` removido do `content` do Tailwind; o CSS vem só de `resources/**`, `app/Enums/**` e das views de paginação do framework. `public/build` recompilado. | `npm run build` |

Verificação desta rodada: `php artisan test` **683 testes, 6632 asserções, verde, nenhum `skip` de QA1/SEC1**; `npx vitest run` 9 verdes; Pint limpo; `composer audit` e `npm audit --audit-level=high` limpos; `npm run build` ok; produtos (lista e segmento) em 390/768/1440 sem rolagem horizontal, ações em linha no desktop, console sem erro/CSP.

### Correções da revisão final (29/11/2026, `M01-revisao.md`)

| Achado | Correção | Testes |
|---|---|---|
| R-01 | Trait `App\Http\Requests\Concerns\ForgetsInput`: `forgetInput()` tira a chave da query string, do corpo de formulário **e** do corpo JSON (antes só uma origem era limpa). Usado em todos os requests do M1 que dependem de "Ver" em outro módulo: `SupplierIndexRequest` (`segment`/`product`, lista e export; `filters()` também descarta as chaves sem a permissão, como segunda defesa), `SupplierRequest` (`product_uuids`) e `ProductRequest` (`supplier_uuids`). Os demais requests (`ProductIndexRequest`, `DocumentIndexRequest`, `PublicBodyIndexRequest`, `DocumentRequest`, `SegmentRequest`) não têm campo de outro módulo. | `tests/Feature/Security/CrossModuleInputSourcesTest.php` (25 casos: query, formulário e JSON; sem "Ver" → ignorado, com "Ver" → aplicado; export confere `meta.filters`). Em GET o corpo de formulário não é lido pelo PHP/Laravel, então ali o caso "form" só confirma que nada passa. |
| S-01 | `DocumentStorage::create()`/`update()` mantêm a conferência rápida antes de gravar o arquivo e conferem a cota de novo **dentro da transação**, depois de `lockForUpdate` na linha da empresa (ordem fixa empresa → documento); na substituição, desconta o tamanho lido com a trava. Se a cota estourar, o PDF recém-gravado é apagado. | `DocumentTest` ("rechecks the quota inside the locked transaction…", simula envio concorrente) |
| S-04 | `DeletionGuard::delete()` ganhou `$beforeDelete` (roda na transação, depois de conferir bloqueios). `SupplierService::delete()` apaga os contatos pelo Eloquent antes do fornecedor: um `supplier_contacts.deleted` por contato na auditoria; a FK `cascade` fica como rede de segurança. | `CadastrosAuditTest` ("audits each contact removed together with a deleted supplier") |

Verificação: `php artisan test` **710 testes, 6719 asserções, verde**; `vendor/bin/pint --test` limpo. Lock de linha só é real em MySQL (SQLite ignora `lockForUpdate`): conferir no `hostinger-dev` junto com as pendências acima.

### Riscos aceitos e backlog

| Achado | Resumo | Decisão | Módulo previsto |
|---|---|---|---|
| SEC1-03 | Seletores carregam todos os produtos/fornecedores da empresa (página pesada com catálogo grande) | Limitar ou trocar por busca paginada (JSON com `q`) quando o catálogo crescer | Depois do M2. _Status 02/01/2027:_ em aberto. O orçamento já limita a lista de fornecedores a 20 (`QuoteController`), mas os seletores gerais ainda não foram conferidos. |
| SEC1-04 (resto) | Arquivo órfão se o processo morrer entre gravar o PDF e o commit da criação | Comando agendado semanal que apaga PDFs de `companies/*/documents/` sem linha e com mais de 24 h | M8 |
| SEC1-05 | PDF poliglota (`%PDF-` + HTML) é aceito; hoje não explorável (sempre `attachment`, `application/pdf`, `nosniff`, CSP) | Regra do projeto: documentos **sempre `attachment`**; teste que falhe com `inline` quando houver visualizador; antivírus indisponível no Hostinger → risco aceito | M2 (teste) / aceito |
| SEC1-06 | Nome do contato do fornecedor (dado pessoal) fica em `audit_logs` sem prazo | Definir retenção/anonimização de `meta.name` de `supplier_contacts.*` com a LGPD | M8 |
| SEC1-07 | Sem rotas aninhadas no M1 | **Obrigatório no M2:** `Route::scopeBindings()` + teste A × A' (filho de outro pai da mesma empresa → 404) em toda rota aninhada (já repassado ao plano do M2) | M2 |
| S-02 (revisão) | `throttle:document-uploads` também conta edições sem arquivo | Renomear para `document-writes` ou aplicar só com arquivo | M2 |
| S-03 (revisão) | Linha do CSV usa `false` como sentinela + `array_filter` | Montar a linha por mapa coluna → valor, filtrando pelas chaves do cabeçalho | M2 |
| S-05 (revisão) | Regra CSS duplicada `.rtable-wide .cell-actions > div` no bloco do tablet | Juntar numa só (`dev-frontend`) | M2 |
| S-06 (revisão) | `app(PermissionResolver::class)->allows(user, Module::X)` repetido em controllers e requests | Helper único (`User::canView(Module)`) antes dos módulos cruzados do M2/M3 | M2 |
| S-07 (revisão) | Seção "Revisão" deste plano sem link para `M01-revisao.md` | Link de uma linha na consolidação do M1 | Consolidação |

## Aceite do diretor de TI (29/11/2026)

**Status: Aceito.** Fluxo do ADR-0015 cumprido: plano → implementação → QA (`M01-qa.md`) e segurança (`M01-seguranca.md`) em paralelo → correções → revisão (`M01-revisao.md`) → correção R-01 (+ S-01, S-04) → aceite.

- Verificado pelo diretor: `php artisan test` com 710 testes verdes, nenhum skip de QA1/SEC1, Pint limpo.
- Pendências no ambiente do Jef: migrations e trava de cota (S-01) em MySQL no `hostinger-dev`; `upload_max_filesize`/`post_max_size` ≥ 12 MB no Hostinger.
- Riscos aceitos e backlog: tabela acima.
