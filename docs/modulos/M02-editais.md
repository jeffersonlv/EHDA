# M02 — Editais

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. Editais, itens, esclarecimentos e status automático estão no código (`TenderService`, `TenderStatusUpdater`, `TenderCalendar`), com o lembrete de sessão por Web Push (ADR-0021). Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015) · **Data:** 2026-11-27 · **Situação:** plano para revisão do diretor de TI (perguntas na seção 8)
- **Linha do roadmap (SPEC 8):** cadastro, itens, documentos do edital, esclarecimentos, job de status automático, fila de pendentes.
- **Base:** M0 aceito (`84e3ece`) e plano do M1 aprovado (`docs/modulos/M01-cadastros.md`, em implementação). Este plano **usa** o que o M1 cria — `PublicBody`, `Product`, `Document`, `DocumentType`, `DocumentStatus`, `DocumentStorage`, `PdfFile`, `DeletionGuard`/`GuardsDeletion`, `Auditable`, `CsvExporter`, `Search::like`, `NavigationBadges`, `components/pagination` — e não altera `BelongsToCompany`, `HasPublicUuid`, `CompanyScopedPolicy` nem o motor de permissões. Se algum nome do M1 mudar na implementação, vale o nome implementado.
- **Este plano não contém código de produção.** Código em inglês; textos em pt_BR via `lang/`.
- **Tamanho:** uma sessão de dev. A ordem de prioridade (e o que cortar se faltar tempo) está na seção 1.4.

---

## 1. Escopo e ADRs

### 1.1 Dentro do M2

1. **Edital** (`tenders`): órgão (UASG), número, objeto, portal/local, data e hora da sessão **digitadas no fuso da empresa** e gravadas em UTC, esclarecimento (texto livre — P2), quem cadastrou.
2. **Itens do edital** (`tender_items`): nº do item, produto/serviço do cadastro, unidade, quantidade. As colunas de resultado do ADR-0010 (`result`, `position`, `awarded_unit_price`, `awarded_total`, `result_informed_at`, `result_informed_by`) **nascem agora**, com `result = pending`. A tela de informar resultado é do M5.
3. **Status do edital** `scheduled` / `pending` e **derivação completa** a partir dos itens (`won`, `partially_won`, `lost` já calculados e testados, embora só o M5 grave resultados). `status_pending` mantido como na SPEC (invariante: `status_pending ⇔ status = pending`).
4. **Job agendado do ADR-0004**: comando `ehda:refresh-tender-status`, a cada minuto pelo cron, idempotente, empresa por empresa com `forCompany()`, sem usuário logado.
5. **Fila de pendentes**: lista de editais com contadores por situação, pendentes primeiro, faixa de destaque, filtro "Pendentes", contador no menu.
6. **Documentos do edital** (ADR-0006): enviar PDFs **específicos** (`documents.tender_id` preenchido) e **anexar documentos gerais** existentes (pivot `document_tender`); alerta quando um documento vence **antes da data da sessão**.
7. **Esclarecimentos**: aba com o texto do campo `clarification` ou estado vazio do protótipo.
8. Permissões do módulo **Editais** (5 ações), exportação CSV, auditoria, exclusão segura.
9. Pendências que o M1 deixou para o M2 (seção 1.2 do M1): FK `documents.tender_id`, bloqueios de exclusão de órgão/produto/documento geral, colunas "Editais"/"Último edital" em Órgãos, aba "Específicas de editais" e "Usado em N editais" em Documentações.

### 1.2 Fora do M2

| Item | Módulo |
|---|---|
| Tela "Informar resultado" (por item, "Aplicar a todos"), posição, valores adjudicados, aba **Resultado** e **Pós-venda**, botão "Informar resultado" | M5 (o botão/aba aparece quando a rota `tenders.results.edit` existir — mesmo padrão `Route::has` do D9 do M0) |
| Bloqueio de exclusão por nota de empenho | M5 (acrescenta motivo em `Tender::deletionBlockers()`) |
| Coluna "Orçamentos" dos itens, "Comparar"/"Solicitar", resumo "Orçamentos" | M3 |
| Resumo "Simulações salvas" | M4 |
| Cartão de pendentes no dashboard, notificação por e-mail | M6 (ADR-0004: "notificação pode ser adicionada depois"). _Atualizado em 02/01/2027:_ o cartão existe no M6; o e-mail saiu no A03 (resumo diário, `SendDailyDigest`) e há aviso por Web Push (ADR-0021, `ehda:send-tender-reminders`). |
| Esclarecimentos estruturados (pergunta, resposta, data, anexo) | P2 — padrão: depois do MVP |
| Valores monetários | Nenhum no M2; nada depende de `financials` |

### 1.3 ADRs

| ADR | Status | Uso no M2 |
|---|---|---|
| 0003 Isolamento | Aceita | `BelongsToCompany` + `HasPublicUuid` em `Tender` e `TenderItem`; 404 entre empresas; bindings aninhados com `scopeBindings()`; job com `forCompany()`; teste A × B em **toda** rota. |
| 0004 Status automático | Aceita | Comando agendado + fuso da empresa (`Company::timezone()`, D7 do M0: banco em UTC). |
| 0006 Documentos | Aceita | Mesma tabela `documents`; específicos com `tender_id`; gerais anexados por pivot; alerta "vence antes da sessão". |
| 0009 Responsivo | Aceita | Seção 4. |
| 0010 Resultado por item | Aceita | Colunas criadas; derivação do status; regra de exclusão. |
| 0012 Permissões | Aceita | `Module::Tenders` (já existe no enum); view/create/update/delete/export. |
| 0013 Suposições de UX | Aceita | Status "Agendado"; campos "Objeto" e "Portal/local"; itens com unidade e quantidade; órgão = UASG. |
| 0014 Hostinger | Aceita | Job pelo cron existente; CSV em stream; consultas paginadas. |
| 0002, 0005, 0015 | Aceitas | Stack, padrão, processo. |

**Nenhum ADR em "Proposta" é usado. Nada bloqueado.**

### 1.4 Ordem de trabalho (e corte)

1. Migrations, enums, models, `TenderStatusResolver` + testes unitários.
2. CRUD de edital com itens + isolamento + permissões.
3. Comando agendado + testes de fuso/idempotência.
4. Lista com fila de pendentes, contador no menu, exportação.
5. Aba Documentos (enviar, anexar, alerta) e aba Esclarecimentos.
6. Bloqueios de exclusão no M1 (tabela 2.8).
7. **Se faltar tempo** (vai para o início do M3, sem afetar o aceite do núcleo): colunas "Editais"/"Último edital" em Órgãos e aba "Específicas de editais" em Documentações.

---

## 2. Banco de dados, models e regras

Convenções do M0/M1: `id` interno, `uuid` v4 (`HasPublicUuid`), `company_id` via `BelongsToCompany` (nunca no `$fillable`), migrations novas e reversíveis, prefixo `2026_11_29_0000NN_`.

### 2.1 `tenders` — `..._000001_create_tenders_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid` | | |
| `company_id` | foreignId → `companies` `cascadeOnDelete` | |
| `public_body_id` | foreignId → `public_bodies` **`restrictOnDelete`** | backstop do bloqueio de exclusão de órgão |
| `number` | string(40) | "PE 045/2026"; trim + espaços colapsados |
| `object` | text nullable | máx. 2.000 |
| `portal` | string(190) nullable | "Compras públicas (eletrônico)" |
| `session_at` | dateTime (UTC) | fuso da empresa só na entrada/exibição |
| `clarification` | text nullable | máx. 10.000 (P2) |
| `status` | string(20) default `scheduled` | enum `TenderStatus`; **só o servidor grava** (fora do `$fillable`) |
| `status_pending` | boolean default false | invariante `⇔ status = pending`; fora do `$fillable` |
| `created_by` | foreignId nullable → `users` `nullOnDelete` | "Cadastrado por … em …" (coluna nova — P5); fora do `$fillable` |
| timestamps | | |

Índices: `unique(company_id, public_body_id, number)`, `index(company_id, status, session_at)` (lista, contadores e job), `index(company_id, session_at)`.

### 2.2 `tender_items` — `..._000002`

| Coluna | Tipo | Regras |
|---|---|---|
| `id`, `uuid`, `company_id` | | `company_id` = do edital |
| `tender_id` | foreignId → `tenders` `cascadeOnDelete` | |
| `product_id` | foreignId → `products` **`restrictOnDelete`** | backstop do bloqueio de exclusão de produto |
| `number` | unsignedSmallInteger | nº do item no edital (1, 2, 7…); único por edital (coluna nova — P5) |
| `unit` | string(30) | padrão = `products.unit`; editável |
| `quantity` | decimal(14,3) | > 0; exibido sem zeros à direita ("400", "12,5") |
| `result` | string(20) default `pending` | enum `TenderItemResult` (ADR-0010); fora do `$fillable` |
| `position` | unsignedSmallInteger nullable | colocação (M5) |
| `awarded_unit_price` | decimal(14,2) nullable | M5 (quando `won`) |
| `awarded_total` | decimal(14,2) nullable | M5 |
| `result_informed_at` | timestamp nullable | M5 |
| `result_informed_by` | foreignId nullable → `users` `nullOnDelete` | M5 |
| timestamps | | |

Índices: `unique(tender_id, number)`, `index(tender_id, result)`, `index(company_id, product_id)`.

### 2.3 `document_tender` — `..._000003` (pivot de documentos gerais anexados)

`document_id` → `documents` **`restrictOnDelete`**, `tender_id` → `tenders` `cascadeOnDelete`, timestamps; `primary(document_id, tender_id)`, `index(tender_id)`. Sem model e sem `company_id` (mesmo raciocínio do D3 do M1). **Mesma empresa nos dois lados e documento geral (`tender_id` nulo) garantidos na escrita** e testados. Coluna nova fora da SPEC — P5.

### 2.4 `documents.tender_id` — `..._000004_add_tender_foreign_key_to_documents_table.php`

Acrescenta a FK prevista no M1: `tender_id` → `tenders` **`restrictOnDelete`** (o `TenderService` apaga os específicos e seus arquivos antes; a FK só impede órfãos). `down()` remove só a FK. Observação para o M6: exclusão de empresa (cascade) precisará apagar filhos na ordem certa — mesma situação de `products.segment_id` no M1.

### 2.5 Enums

- `App\Enums\TenderStatus`: `scheduled` (Agendado), `pending` (Pendente), `won` (Venceu todos os itens), `partially_won` (Venceu parte dos itens), `lost` (Nenhum item vencido). Método `label()` e `tone()` (token de status: `info`/`warning`/`success`/`success`/`neutral` — nunca `brand`, D10 do M0).
- `App\Enums\TenderItemResult`: `pending`, `won`, `lost`, `disqualified`, `ineligible`, `challenged` (rótulos: Pendente, Venceu, Perdeu, Desclassificado, Inabilitado, Impugnado).
- `DocumentType` (M1) ganha `notice` (Edital) e `proposal` (Proposta) — **só oferecidos para documentos específicos**; o formulário de documento geral do M1 continua com a lista atual (P5).

### 2.6 Regra do status (servidor)

`App\Services\Tenders\TenderStatusResolver::derive(iterable<TenderItemResult> $results, bool $sessionPassed): TenderStatus` — função pura:

| Itens | Sessão passou? | Status |
|---|---|---|
| nenhum item **ou** algum `pending` | não | `scheduled` |
| nenhum item **ou** algum `pending` | sim | `pending` |
| todos informados, todos `won` | qualquer | `won` |
| todos informados, ≥ 1 `won` | qualquer | `partially_won` |
| todos informados, nenhum `won` | qualquer | `lost` |

`sessionPassed = session_at <= now (UTC)` — o instante da sessão já conta como "passou".

`App\Services\Tenders\TenderStatusUpdater::refresh(Tender $tender, CarbonImmutable $now): bool` — recalcula com uma consulta agregada dos resultados, grava `status` e `status_pending` (`= status === pending`) **só se mudou** (`saveQuietly` + auditoria própria `tenders.status_changed` com `from`/`to`/`trigger` = `job`|`user`), devolve se mudou. Chamado por: `TenderService` (criar/editar edital ou itens), comando agendado e, no M5, pela tela de resultado.

Consequências:
- Adiar a sessão de um edital `pending` sem resultado informado volta para `scheduled`.
- Exibição "Venceu 3 de 5 itens" e "0 de 6 itens com resultado" via `withCount` por resultado (sem N+1).
- "Impugnado" no protótipo não é status novo: exibe-se o selo "Impugnado" quando `status = lost` e **todos** os itens são `challenged` (P3).

### 2.7 Models

| Model | Traits | Relações e métodos |
|---|---|---|
| `Tender` | `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion` | `publicBody(): BelongsTo`; `items(): HasMany` (ordem `number`); `documents(): HasMany` (específicos, `tender_id`); `generalDocuments(): BelongsToMany` (`document_tender`, `withTimestamps`); `creator(): BelongsTo(User)`; casts `session_at` → `immutable_datetime`, `status` → `TenderStatus`; `localSessionAt(): CarbonImmutable` (no fuso da empresa); `sessionDate(): string Y-m-d` local; escopos `scopeFilter(array)` (q, status/aba, órgão, período), `scopeQueueOrder()` (seção 3.2); `deletionBlockers()` |
| `TenderItem` | `HasFactory`, `BelongsToCompany`, `HasPublicUuid`, `Auditable` | `tender()`, `product()`, `informedBy()`; casts `quantity` decimal:3, `result` → enum, `awarded_*` decimal:2; `isLocked()` = `result !== pending` |
| `Document` (M1) | — | acrescenta `tender(): BelongsTo`, `tenders(): BelongsToMany` (gerais anexados), `scopeSpecific()`, `expiresBefore(CarbonInterface $localDate): bool` (`valid_until !== null && valid_until < data local da sessão`); `deletionBlockers()` ganha "anexado a N editais" |
| `PublicBody` (M1) | — | `tenders(): HasMany`; `deletionBlockers()` ganha "tem N editais" |
| `Product` (M1) | — | `tenderItems(): HasMany`; `deletionBlockers()` ganha "usado em itens de N editais" |

Serviços (controllers não usam `DB` nem `Storage`, testes de arquitetura do M0/M1):

- `App\Support\CompanyClock` — conversão única de fuso:
  - `toUtc(string $date, string $time, Company): CarbonImmutable` — `createFromFormat('Y-m-d H:i', …, $company->timezone())`; **horário inexistente** (lacuna do horário de verão) é detectado por ida e volta (formatar de novo no fuso e comparar) e lança `ValidationException` "Esse horário não existe no fuso da empresa (mudança de horário de verão)."; **horário ambíguo** (fim do horário de verão) fica na **primeira** ocorrência (comportamento do PHP, coberto por teste);
  - `today(Company)`, `startOfDayUtc`/`endOfDayUtc(date, Company)` para filtros de período.
- `App\Services\Tenders\TenderService`
  - `save(Tender, array $data, User)`: transação; trava o edital em edição (`lockForUpdate`); resolve órgão por UUID **na empresa**; grava campos; sincroniza itens (abaixo); chama `TenderStatusUpdater::refresh(…, now)`; em criação grava `created_by`.
  - Sincronização de itens (padrão dos contatos do M1): item com `uuid` → atualiza (o `uuid` precisa ser item **deste** edital); sem `uuid` → cria; ausente → apaga. Item com `isLocked()` (resultado informado — só existe a partir do M5) **não pode** ser apagado nem ter produto/quantidade/unidade alterados → `ValidationException`. Produtos resolvidos por UUID com escopo da empresa; quantidade resolvida ≠ enviada ⇒ erro.
  - `delete(Tender)`: via `DeletionGuard`; em transação apaga pivot, itens e documentos específicos; arquivos dos específicos apagados **depois do commit** (`DocumentStorage`).
- `App\Services\Tenders\TenderDocumentService`
  - `upload(Tender, UploadedFile, array)`: `DocumentStorage::store` + `Document` com `tender_id` atribuído no servidor (fora do `$fillable`); tipos permitidos: todos de `DocumentType`.
  - `attach(Tender, list<uuid>)`: `Document::general()->whereIn('uuid', …)` (escopo da empresa); contagem ≠ ⇒ `ValidationException`; `syncWithoutDetaching`; audita `tenders.documents_attached` (UUIDs).
  - `detach(Tender, Document)`: só gerais anexados; audita `tenders.documents_detached`.
  - `deleteSpecific(Tender, Document)`: linha + arquivo depois do commit; audita.
- Alerta de validade (ADR-0006): `TenderDocumentAlerts::for(Tender)` → documentos (gerais anexados **e** específicos com validade) com `expiresBefore(sessionDate local)`. Regra: o documento vale **até o fim do dia** de `valid_until`; vencer **no dia** da sessão **não** alerta; vencer no dia anterior alerta. Comparação sempre com a **data local** da sessão (sessão 23h30 em São Paulo = dia seguinte em UTC).

### 2.8 Exclusão segura — atualização da tabela 2.9 do M1

| Registro | Bloqueado quando | Efeito quando permitido | Entra em |
|---|---|---|---|
| **Edital** (novo) | algum item com `result ≠ pending` ("Edital com resultado informado não pode ser excluído"); tem nota de empenho (M5) | apaga itens, vínculos com documentos gerais, documentos específicos e seus arquivos; documentos gerais ficam intactos | **M2** (empenho no M5) |
| Item do edital (novo) | `result ≠ pending` (não sai nem muda produto/quantidade/unidade) | apaga | **M2** (efeito real a partir do M5) |
| Órgão público | tem **qualquer** edital ("Este órgão tem N editais.") | apaga | **M2** (+ FK `restrict` em `tenders.public_body_id`) |
| Segmento | tem produtos | — | M1 (sem mudança) |
| Produto | está em **item de edital** ("Usado em itens de N editais."); orçamento (M3); simulação (M4) | apaga vínculos com fornecedores | item de edital no **M2** (+ FK `restrict` em `tender_items.product_id`) |
| Fornecedor / contato | orçamento ou compra | — | M3/M5 (sem mudança) |
| Documento geral | **anexado a algum edital** ("Anexado a N editais. Desvincule nos editais ou use Substituir.") | apaga linha e arquivo | **M2** (+ FK `restrict` em `document_tender.document_id`) |
| Documento específico (novo) | — (excluído pela aba do edital) | apaga linha e arquivo | **M2** |

O `dev-backend` atualiza a tabela 2.9 do M1 com estas linhas (texto "M2" passa a "feito") ao entregar.

### 2.9 Factories e seed

- `TenderFactory` (estados `scheduled()` com sessão em +N dias, `pendingSession()` com sessão no passado e status já `pending`, `withItems(int)`); `TenderItemFactory` (estado `result(TenderItemResult)` que preenche `result_informed_*`).
- Seed idempotente (empresa A, dados do protótipo): 11 editais — 3 pendentes (PE 045, PE 088, DL 017), 3 agendados, e 5 com resultados gravados direto pelo seeder (2 `partially_won`, 1 `lost` com perdeu/desclassificado/inabilitado, 1 `lost` todo `challenged`, 1 `lost`) para exercitar filtros e selos antes do M5; PE 045 com 6 itens, 5 gerais anexados (1 vencendo antes da sessão) e 2 específicos com PDF mínimo. Status de todos calculado pelo `TenderStatusUpdater` (nunca escrito à mão). Empresa B: 2 editais com números/órgãos diferentes dos da A.

---

## 3. Rotas, controllers, Form Requests e policies

### 3.1 Rotas — `routes/tenders.php` (acrescentar `'tenders'` ao `foreach` de `bootstrap/app.php`)

Grupo `Route::middleware(['auth', 'company'])`. `{tender}` por UUID (escopo global ⇒ outra empresa = **404**). Rotas filhas com `->scopeBindings()`: `{document}` resolve por `Tender::documents()` (específicos) e `{generalDocument}` por `Tender::generalDocuments()` (anexados) — documento de outro edital, mesmo da própria empresa, = **404**. Toda rota com `->can(...)` e `$this->authorize(...)` no controller.

| Método | URI | Nome | Autorização |
|---|---|---|---|
| GET | `/tenders` | `tenders.index` | `viewAny` (`?tab=&q=&public_body=&period=&from=&to=`) |
| GET | `/tenders/export` | `tenders.export` | `export` · `throttle:10,1` |
| GET | `/tenders/create` · POST `/tenders` | `tenders.create` · `tenders.store` | `create` |
| GET | `/tenders/{tender}` | `tenders.show` | `view` (aba Dados e itens) |
| GET | `/tenders/{tender}/edit` | `tenders.edit` | `update` |
| PUT | `/tenders/{tender}` | `tenders.update` | `update` |
| DELETE | `/tenders/{tender}` | `tenders.destroy` | `delete` |
| GET | `/tenders/{tender}/documents` | `tenders.documents.index` | `view` |
| POST | `/tenders/{tender}/documents` | `tenders.documents.store` | `update` (envio de específico) · `throttle:30,1` |
| POST | `/tenders/{tender}/documents/attach` | `tenders.documents.attach` | `update` **e** `Document viewAny` (listar gerais) |
| DELETE | `/tenders/{tender}/general-documents/{generalDocument}` | `tenders.documents.detach` | `update` |
| DELETE | `/tenders/{tender}/documents/{document}` | `tenders.documents.destroy` | `update` |
| GET | `/tenders/{tender}/documents/{document}/download` | `tenders.documents.download` | `view` · `throttle:60,1` (só específicos) |
| GET | `/tenders/{tender}/clarifications` | `tenders.clarifications` | `view` |

Observações:
- `/export` e `/create` antes de `/{tender}`.
- Documento **geral** anexado baixa pela rota do M1 `documents.download` (exige `documents.view`); sem essa permissão a aba mostra nome, validade e alerta, sem link (P6).
- Itens e esclarecimento são editados no formulário do edital (sem rotas próprias; `update`).
- Nenhuma rota fora de `auth`; nenhuma URL assinada.

### 3.2 Controllers

`TenderController` (resource + `export`), `TenderDocumentController` (`index`, `store`, `attach`, `detach`, `destroy`, `download`), `TenderClarificationController` (`__invoke`). Finos: autorizam, validam, chamam serviço, redirecionam com `flash`.

**Lista / fila de pendentes (`index`)**
- Abas com contadores (uma consulta `selectRaw count … group by status`): **Todos**, **Pendentes** (`pending`), **Agendados** (`scheduled`), **Com itens vencidos** (`won` + `partially_won`), **Sem itens vencidos** (`lost`), **Impugnados** (`lost` e todos os itens `challenged` — P3).
- Filtros: busca `q` (número, objeto, nome do órgão, UASG — `Search::like`), órgão (UUID da empresa; de outra empresa ⇒ lista vazia, sem erro), período `recent` (padrão: últimos 90 dias + futuras, **pendentes sempre incluídos** — P10), `next7`, `this_month`, `all`, `custom` (`from`/`to`, datas locais convertidas por `CompanyClock`).
- Ordem `scopeQueueOrder()`: pendentes primeiro (sessão mais antiga primeiro), depois agendados (sessão mais próxima primeiro), depois os demais (mais recentes primeiro) — `orderByRaw` com `CASE` sobre constantes, sem entrada do usuário.
- Faixa de destaque quando há pendentes: "N editais com sessão encerrada aguardam o resultado dos itens." + texto do ADR-0004.
- Paginação 20, `withQueryString()`. Eager load: `publicBody`, contagens de itens por resultado.
- **Export** usa o mesmo `filter()`.

**Menu:** item `tenders.index` em `config/ehda.php` ganha `'badge' => 'tenders.pending'`; `NavigationBadges` (M1) resolve com `Tender::where('status', pending)->count()` se o usuário tem `tenders.view`; `null` quando 0.

### 3.3 Form Requests

| Request | Regras |
|---|---|
| `TenderIndexRequest` | `tab` in (`all`,`pending`,`scheduled`,`won`,`lost`,`challenged`); `q` max 100; `public_body` uuid nullable; `period` in lista; `from`/`to` `date_format:Y-m-d`, `to ≥ from`, intervalo ≤ 3 anos |
| `TenderRequest` (store/update) | `public_body` required uuid `exists` em `public_bodies` **da empresa**; `number` required max 40, único por empresa + órgão (ignora o próprio); `session_date` required `date_format:Y-m-d` (2000–2099); `session_time` required `date_format:H:i`; **sessão no passado** → erro "A data da sessão já passou. Confira a data informada." na criação e quando a data/hora muda na edição (manter o valor salvo é permitido) — P1; horário inexistente no fuso → erro (via `CompanyClock`); `object` nullable max 2000; `portal` nullable max 190; `clarification` nullable max 10000; `items` required array **min 1** (P4) max 300; `items.*.uuid` `prohibited` na criação, na edição nullable uuid distinct e `exists` em `tender_items` **com `tender_id` deste edital**; `items.*.number` required integer 1–9999 distinct; `items.*.product` required uuid exists na empresa; `items.*.quantity` required numeric `gt:0` max 9.999.999.999,999 (aceita vírgula decimal — normalizada em `prepareForValidation`; msg "A quantidade deve ser maior que zero."); `items.*.unit` nullable max 30 (vazio ⇒ unidade do produto; produto sem unidade e campo vazio ⇒ erro) |
| `TenderDocumentRequest` | `file` required `extensions:pdf` `mimetypes:application/pdf` `max:10240` + `PdfFile` (M1); `type` required enum `DocumentType`; `name` nullable max 190 (vazio ⇒ nome original sem extensão); `valid_until` nullable como no M1 |
| `AttachTenderDocumentsRequest` | `document_uuids` required array min 1 max 50; `.*` uuid distinct |

Campos `company_id`, `status`, `status_pending`, `created_by`, `tender_id`, `path`, `result*`, `position`, `awarded_*` enviados no corpo são ignorados (fora do `$fillable` e das regras).

### 3.4 Policy

`TenderPolicy extends CompanyScopedPolicy` com `module()` = `Module::Tenders` (descoberta automática; coberta pelo teste de arquitetura do M0). Nenhum método extra: documentos, itens e esclarecimento usam `view`/`update` do edital (P6). `TenderItem` não tem rota nem policy própria.

### 3.5 Comando agendado (ADR-0004)

`App\Console\Commands\RefreshTenderStatus` — `ehda:refresh-tender-status`:

1. `$now = CarbonImmutable::now('UTC')` capturado **uma vez** (determinístico, testável com `travelTo`).
2. Para cada empresa (`Company::query()->select('id')->cursor()` — `Company` não tem escopo de empresa): `Tender::forCompany($company)->where('status', scheduled)->where('session_at', '<=', $now)->chunkById(200, …)`.
3. Cada edital: transação, `lockForUpdate` + releitura da condição (um usuário pode ter adiado a sessão no meio), `TenderStatusUpdater::refresh($tender, $now)` (trigger `job`; auditoria com `user_id` nulo e `company_id` do edital).
4. Saída: "Editais marcados como pendentes: N". Exceção num edital é registrada no log e não interrompe os demais.

Idempotência: só seleciona `scheduled` com sessão vencida; depois de marcado vira `pending` e não é mais selecionado; `refresh` só grava/audita se mudou. Rodar duas vezes = zero alterações e zero auditoria na segunda.

Fuso: a comparação é em UTC (`session_at` já é o instante absoluto), então **o fuso não entra no job**; ele entra na conversão da entrada (`CompanyClock::toUtc`). Os testes provam as duas pontas juntas.

`routes/console.php`: `Schedule::command('ehda:refresh-tender-status')->everyMinute()->withoutOverlapping(5)` **antes** do `queue:work` (a ordem do arquivo importa). Atraso máximo ≈ 1 minuto após o horário da sessão (P9). Sem fila: é rápido e roda pelo cron do hPanel (ADR-0014).

### 3.6 Auditoria

`tenders.{created,updated,deleted,exported,status_changed,documents_attached,documents_detached,delete_blocked}`, `tender_items.{created,updated,deleted}` (via `Auditable`; em `tenders.updated`, `session_at` registrado em UTC ISO-8601; `clarification` e `object` só como `"changed"`), documentos específicos pelas ações `documents.*` do M1 com `meta.tender` (UUID). Export com `meta.filters` e `meta.rows`. Job: `tenders.status_changed` com `user_id` nulo e `meta.trigger = job`.

### 3.7 Exportação CSV

`CsvExporter` do M1 (BOM, `;`, neutralização de fórmula). Colunas: Número; Órgão; UASG; Objeto; Portal/local; Sessão (`d/m/Y H:i` no fuso da empresa); Fuso; Situação (rótulo, incluindo "Impugnado"); Itens; Itens com resultado; Itens vencidos; Documentos vinculados; Documentos vencendo antes da sessão; Cadastrado por; Cadastrado em. Sem valores monetários.

---

## 4. Telas (protótipo `design/canvas/` + `Resp03–07`) e responsividade

Comum: `<x-layouts.app>` + `<x-page-header>`; botões só com `@canModule('tenders', ação)` (apresentação). Datas `d/m/Y` e `H:i` **no fuso da empresa**. Selos por token de status. Estado vazio com chamada para "Novo edital". Breakpoints do ADR-0009.

Componentes novos: `components/tenders/status-badge` (status + "Impugnado"), `components/tenders/header` (cabeçalho comum do detalhe: número, selo, "N de M itens com resultado", órgão · UASG · objeto, Editar/Excluir, faixa "A sessão ocorreu em … Informe o resultado de cada item…" quando `pending` — o botão "Informar resultado" só com `Route::has('tenders.results.edit')`), `components/tenders/tabs` (Dados e itens · Documentos (N) · Esclarecimentos; Resultado e Pós-venda só quando as rotas do M5 existirem).

| Tela | Protótipo | Conteúdo | 390 px | 768 px | 1440 px |
|---|---|---|---|---|---|
| Editais — lista / fila | `Editais`, `Resp03Editais` | Abas com contadores; faixa de pendentes; busca; filtros Resultado/Órgão/Sessão + "Limpar filtros"; colunas Número, Órgão (+ UASG), Sessão, Itens, Resultado por item (selo + "6 itens sem resultado" / "Sessão em 26/11" / "Venceu 2 de 3 itens" + resumo "2 venceu · 1 perdeu"); linha pendente com fundo de destaque (`warning-soft`); rodapé "Mostrando N de M editais · pendentes primeiro, depois por data da sessão"; Exportar, Novo edital | abas e filtros em pílulas roláveis; cards com todos os campos | cards em 2 colunas | tabela |
| Edital — form (novo/editar) | `EditalForm`, `Resp04EditalForm` | Resumo de erros ("Corrija os N campos destacados"); **1. Identificação**: Órgão/unidade compradora (UASG)* (select com "Nome — Unidade (UASG n)"; link "Cadastrar órgão" se `public_bodies.create`), Número*, Data da sessão*, Horário da sessão* + legenda do fuso ("Horário de Brasília" para `America/Sao_Paulo`, senão o identificador), Portal/local, Objeto, Esclarecimento (textarea, âncora `#clarification`); texto "O status inicial é 'Agendado'…"; **2. Itens**: linhas Alpine (Item nº, Produto/serviço, Quantidade, Unidade — preenchida pela unidade do produto ao escolher), Adicionar item, remover; link "Cadastrar produto" se `products.create`; itens com resultado aparecem travados (M5); **3. Documentos**: só o texto "Depois de salvar, envie arquivos e anexe documentos gerais na aba Documentos." (P7) | 1 coluna; itens em cards editáveis; erro no campo; **Salvar fixo no rodapé** | 2 colunas; itens em tabela compacta | 2 colunas; itens em tabela |
| Edital — dados e itens | `EditalDetalhe`, `Resp05EditalDetalhe` | Cabeçalho + abas; "Dados do edital" (Órgão, UASG, Unidade compradora, Número, Sessão, Portal/local, Resultado "N de M itens informados", Cadastrado por … em …); "Itens (N)" (Item, Produto/serviço + tipo, Quantidade + unidade, Resultado do item — "Pendente · posição e valor após o resultado"); "Adicionar item" leva ao form (`#items`); **Resumo** lateral: Resultado, Documentos ("7 vinculados · 1 vence antes da sessão"), Esclarecimentos ("Nenhum"/"Registrado") — sem Orçamentos/Simulações/Pós-venda no M2 | abas em pílulas; itens em cards; resumo abaixo | itens em tabela; resumo abaixo | tabela + resumo lateral |
| Edital — documentos | `EditalDocumentos`, `Resp06EditalDocumentos` | Faixa de alerta "N documento(s) vence(m) antes da sessão de dd/mm/aaaa" (só enquanto `scheduled`); **Documentos gerais vinculados (N)**: Documento, Validade, Situação (selo do M1 + "antes da sessão"), ações Baixar (se `documents.view`), Substituir (link `documents.edit` se `documents.update`), Desvincular; botão **Anexar documentos gerais** abre gaveta (`<dialog>` + Alpine CSP) com busca local e checkboxes dos gerais **ainda não vinculados**, "Selecionados: N", "Vincular N documentos"; **Documentos específicos (N)**: Arquivo + tamanho, Tipo, Validade, Enviado em, Baixar, Excluir; envio: `<input type=file accept=application/pdf>` + Tipo + Validade (a área "arraste aqui" é o próprio input estilizado, sem JS de upload) | cards com validade e situação; gaveta em tela cheia | cards | tabelas + gaveta lateral |
| Edital — esclarecimentos | `EditalEsclarecimentos`, `Resp07EditalEsclarecimentos` | Com texto: o esclarecimento (quebras de linha preservadas, `{{ }}` + `nl2br(e())`) e "Editar esclarecimento"; sem texto: estado vazio do protótipo ("Nenhum esclarecimento registrado" + explicação) e botão "Registrar esclarecimento" → `tenders.edit#clarification` (se `update`) | 1 coluna | idem | idem |
| Órgãos (M1) | `Orgaos` | colunas **Editais** (nº) e **Último edital** (data da sessão local) — `withCount` + `withMax` | campos no card | | |
| Documentações (M1) | `Documentacoes` | aba **Específicas de editais (N)** (Documento, Edital — link para a aba Documentos do edital, Tipo, Validade, Situação) visível com `documents.view` **e** `tenders.view`; coluna **Usado em N editais** nos gerais | cards | | |

Confirmação de exclusão do edital (`x-confirm-form`) informa o que será apagado ("6 itens e 2 documentos específicos; os documentos gerais continuam no cadastro"). Bloqueio aparece em `x-flash`. Alvos ≥ 44 px abaixo de 1024; sem rolagem horizontal; nenhuma informação da tabela some no card; nenhum hexadecimal nas views.

---

## 5. Testes obrigatórios (Pest)

Padrão M0/M1: dados das outras empresas criados **antes** do `actingAs`; helpers `memberFor`, `companyAdminFor`, `platformAdmin`, `roleOf`; `Storage::fake('local')`; `travelTo` para o relógio.

### 5.1 Isolamento A × B — `tests/Feature/Tenancy/TendersIsolationTest.php`

1. **Inventário de rotas:** dataset com todas as rotas `tenders.*`; falha se surgir rota `tenders.*` fora do dataset.
2. Admin da A em toda rota com parâmetro usando UUID de edital da B → **404** (GET/PUT/DELETE/POST de documentos, download); nada da B muda.
3. **Escopo aninhado:** na própria empresa, documento específico do edital X pela URL do edital Y → 404; geral não anexado ao edital → 404 no `detach`; documento **geral** pela rota `tenders.documents.download` → 404.
4. Formulários da A com UUIDs da B em `public_body`, `items.*.product`, `items.*.uuid`, `document_uuids[]` → erro de validação; nenhum vínculo entre empresas (`document_tender` só com pares da mesma empresa; `tender_items.product_id` sempre da empresa do edital). `items.*.uuid` de **outro edital da mesma empresa** → erro.
5. Lista, contadores, contador do menu e export da A não contêm editais/órgãos da B (com busca e filtro `public_body` da B → vazio, sem 500).
6. `company_id`, `status`, `status_pending`, `created_by`, `result` no corpo são ignorados.
7. Mesmo número de edital e mesmo órgão-UASG podem existir em A e B.
8. Admin da plataforma → **404** em todas as rotas do inventário.
9. Arquivo específico gravado em `companies/{uuid da A}/documents/{uuid}.pdf` e `tender_id` = edital da A.

### 5.2 Comando agendado — `tests/Feature/Tenders/RefreshTenderStatusCommandTest.php`

Sem `actingAs` em todos (prova que o escopo fail-closed não esconde nada porque o comando usa `forCompany()`):
1. Sessão às 09:00 (empresa São Paulo, gravada 12:00 UTC): `travelTo` 11:59:59 UTC → continua `scheduled`; 12:00:00 → `pending` e `status_pending = true` (fronteira `<=`).
2. **Idempotência:** rodar duas vezes → segunda execução não altera `updated_at`, não cria auditoria e informa 0.
3. **Duas empresas, dois fusos:** A em `America/Sao_Paulo`, B em `America/Manaus`, ambas com sessão digitada "10:00" do mesmo dia; às 13:30 UTC só a A vira pendente; às 14:00 UTC as duas. Cada auditoria com o `company_id` certo e `user_id` nulo.
4. Edital `scheduled` com todos os itens já informados (via factory) vira `won`/`partially_won`/`lost`, não `pending`.
5. Edital `pending`, `won` e `lost` não são tocados; edital com sessão futura não é tocado.
6. Corrida: sessão adiada entre a seleção e a trava → não marca (releitura da condição).
7. Falha num edital não impede os demais (mock do updater lançando para um).
8. `Schedule` contém `ehda:refresh-tender-status` a cada minuto, com `withoutOverlapping`, antes do `queue:work`.
9. Arquitetura: o comando não usa `withoutGlobalScope('company')`.

### 5.3 Datas, fuso e horário de verão — `tests/Feature/Tenders/TenderSessionTimezoneTest.php` + `tests/Unit/Support/CompanyClockTest.php`

- **Virada do dia:** "09/12/2026 23:30" em São Paulo grava `2026-12-10 02:30:00` UTC; detalhe, lista e CSV mostram 09/12/2026 23:30; "Sessão em 09/12".
- Mesmo instante exibido em empresa com outro fuso mostra a hora local dela; trocar o fuso da empresa **mantém o instante** e muda a exibição (P8).
- Filtros: `this_month` em 31/12 às 23:30 local inclui sessão de 31/12 23:30 e exclui 01/01 00:30; `next7` conta dias locais; `custom` com `to` inclui o dia inteiro local.
- **Horário de verão** (empresa em `America/New_York`): 14/03/2027 02:30 (lacuna) → erro de validação com a mensagem do `CompanyClock`; 07/11/2027 01:30 (ambíguo) → primeira ocorrência (`05:30` UTC); sessão às 02:00 do dia seguinte ao início do horário de verão marcada pelo job no instante UTC correto.
- "Sessão no passado": criar com ontem → erro; editar outro campo de edital cuja sessão já passou → aceito; mudar a data para o passado → erro; agora + 1 minuto → aceito.
- Alerta de documento com a data **local**: sessão 09/12 23:30 SP; documento válido até 09/12 → **sem** alerta (em UTC seria 10/12 e alertaria); válido até 08/12 → alerta; validade nula → sem alerta.

### 5.4 Derivação do status — `tests/Unit/Tenders/TenderStatusResolverTest.php` + `tests/Feature/Tenders/TenderStatusUpdaterTest.php`

- Dataset com todas as combinações da tabela 2.6: sem itens (antes/depois da sessão); 1 item de cada resultado; todos `won`; `won` + `lost`; `won` + `pending` (antes/depois); todos `challenged`; `lost` + `disqualified` + `ineligible`; muitos itens.
- Invariante `status_pending ⇔ status = pending` depois de qualquer `refresh`.
- Adiar a sessão de um `pending` sem resultado → `scheduled`; antecipar para o passado (via serviço, sem a regra do form) → `pending`.
- Criar edital salva `scheduled` com `created_by`; `refresh` sem mudança não grava nem audita.
- Contagens "N de M itens com resultado", "Venceu X de Y itens" e selo "Impugnado".

### 5.5 Permissões — `tests/Feature/Permissions/TendersPermissionTest.php`

Dataset ação × rota com perfil vazio + `PermissionManager`:
- sem `tenders.view` → 403 em lista/detalhe/abas/download e item fora do menu (e sem contador);
- só `view` → 200 na lista, detalhe e abas; 403 em create/store/edit/update/destroy/export/upload/attach/detach;
- cada ação sozinha libera só a sua rota; `deny` individual sobre perfil que permite → 403; `allow` sobre perfil que nega → passa;
- Operador padrão: cria e edita, 403 em excluir e exportar;
- `attach` com `tenders.update` sem `documents.view` → 403; download de geral na aba sem `documents.view` → link ausente e 403 na rota do M1;
- botões Novo/Editar/Excluir/Exportar/Anexar/Enviar ausentes no HTML sem a ação; aba Específicas em Documentações some sem `tenders.view`.

### 5.6 Funcionais

- **Edital/itens** (`TenderCrudTest`): criar com 3 itens; unidade padrão do produto; quantidade com vírgula ("12,5"); quantidade 0/negativa → "A quantidade deve ser maior que zero."; sem itens → erro; nº de item repetido → erro; número duplicado no mesmo órgão → erro e em outro órgão → aceito; editar trocando, criando e removendo itens; item com resultado (factory) não pode ser removido/alterado; mais de 300 itens → erro; busca por número, objeto, órgão e UASG; abas e contadores; ordem da fila; período padrão inclui pendente antigo; paginação com query string.
- **Documentos do edital** (`TenderDocumentsTest`): enviar específico (tipo `notice`), nome padrão = nome original; baixar (`application/pdf`, `attachment`, `no-store`); excluir específico apaga arquivo; anexar 2 gerais; anexar já anexado não duplica; anexar específico ou de outra empresa → erro; desvincular; lista da gaveta não mostra os já vinculados; alerta e faixa só enquanto `scheduled`; upload malicioso (casos 5.5 do M1: PHP renomeado, MIME falso, > 10 MB, vazio) → 422 sem arquivo gravado.
- **Esclarecimentos**: sem texto → estado vazio e botão para o form; com texto → exibido escapado (`<script>` aparece como texto) e quebras preservadas.
- **Exclusão segura** (`TenderDeletionTest` + acréscimos nos testes do M1): edital com item `won` → bloqueado, mensagem, `tenders.delete_blocked`, nada apagado; edital pendente sem resultado → apaga itens, pivot, específicos e arquivos (depois do commit), gerais intactos; órgão com edital → bloqueado; produto em item → bloqueado; documento geral anexado → bloqueado com "Anexado a N editais"; depois de desvincular → exclui. FKs `restrict` impedem exclusão direta por query (teste de banco).

### 5.7 Exportação, auditoria, arquitetura, seed

- CSV: cabeçalho, BOM, `;`, só a empresa, filtros da lista, sessão no fuso local, `=HYPERLINK(...)` no número/objeto neutralizado, auditoria `tenders.exported` com `rows`.
- Auditoria: criar/editar/excluir edital e itens, anexar/desvincular, status pelo usuário e pelo job (`user_id` nulo) — `company_id` sempre certo; `object`/`clarification` só como `"changed"`.
- Arquitetura (acréscimos): rotas `tenders.*` com `auth`, `company` e `can:`; `Tender` implementa `GuardsDeletion`; `status`, `status_pending`, `created_by`, `result*` fora do `$fillable` de `Tender`/`TenderItem`; `TenderItem` usa `BelongsToCompany`.
- Seed: contagens das duas empresas; idempotente; 3 pendentes na A; status coerente com `TenderStatusResolver`. Navegação: item Editais acende com a rota e `view`; contador = pendentes.

---

## 6. Critérios de aceite (verificáveis)

| # | Critério | Como verificar |
|---|---|---|
| A1 | Suíte verde | `php artisan test` sem `skip`, `npx vitest run`, `vendor/bin/pint --test` |
| A2 | Migrations reversíveis | `migrate:fresh --seed` → `migrate:rollback --step=4` → `migrate` sem erro (SQLite; MySQL no `hostinger-dev`) |
| A3 | Isolamento | `TendersIsolationTest` verde com inventário completo; logado como `a1`, nada da B em lista, contadores, menu, CSV; UUID da B na URL → 404; documento de outro edital → 404 |
| A4 | Permissões | `TendersPermissionTest` verde; `a2` (Operador) cria/edita, não vê Excluir/Exportar e recebe 403 ao forçar |
| A5 | Fuso | criar edital "09/12/2026 23:30" → banco `2026-12-10 02:30:00`; tela mostra 09/12/2026 23:30 |
| A6 | Job | com o seed, `travelTo` depois de uma sessão agendada e `php artisan ehda:refresh-tender-status` → "marcados: 1"; repetir → "marcados: 0"; `schedule:list` mostra o comando a cada minuto antes do `queue:work` |
| A7 | Fila de pendentes | lista abre com pendentes primeiro, faixa "N editais com sessão encerrada…", aba Pendentes com contagem certa, contador no menu = pendentes |
| A8 | Status derivado | seed mostra "Pendente", "Agendado", "Venceu 2 de 3 itens", "Nenhum item vencido", "Impugnado"; `TenderStatusResolverTest` cobre a tabela 2.6 |
| A9 | Documentos | enviar PDF específico, anexar gerais, desvincular, baixar; geral vencendo antes da sessão aparece com "antes da sessão" e faixa; arquivo em `storage/app/private/companies/{uuid}/documents/` |
| A10 | Exclusão segura | edital com item informado não exclui; órgão com edital, produto em item e geral anexado não excluem (mensagens da tabela 2.8); edital excluído leva itens e específicos (arquivos somem), gerais ficam |
| A11 | Esclarecimentos | aba vazia mostra o estado vazio do protótipo; texto salvo aparece escapado |
| A12 | CSV | abre no Excel/LibreOffice pt-BR; sessão no fuso local; fórmula neutralizada; `tenders.exported` |
| A13 | Auditoria | toda escrita do M2 e cada mudança de status (usuário e job) gera linha com `company_id` certo |
| A14 | Responsivo | QA em **390, 768, 1440 px** contra `Editais`, `EditalForm`, `EditalDetalhe`, `EditalDocumentos`, `EditalEsclarecimentos` e `Resp03–07`: cards sem perder campo, abas/filtros em pílulas, itens do form em cards, Salvar fixo no rodapé, gaveta em tela cheia no celular, alvos ≥ 44 px, sem rolagem horizontal, sem violação de CSP |
| A15 | M1 atualizado | tabela 2.9 do M1 com as linhas do M2; colunas Editais/Último edital e aba Específicas (ou registrado como adiado para o M3, seção 1.4) |
| A16 | Tradução e dependências | `TranslationKeysTest` verde; nenhum pacote novo; `composer audit` e `npm audit --audit-level=high` limpos |

---

## 7. Decisões deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | `status` gravado (desnormalizado) e recalculado só pelo `TenderStatusUpdater`; `status_pending` mantido com invariante `⇔ pending` | Filtro, contagem e índice baratos; SPEC/ADR-0004 mantidos; um único ponto de verdade. |
| D2 | Job = comando Artisan agendado a cada minuto, síncrono, por empresa com `forCompany()` | ADR-0003/0004/0014: sem fila extra, sem usuário logado, idempotente pela própria condição de seleção. |
| D3 | Banco em UTC; conversão de entrada e filtros num único `CompanyClock`; lacuna de horário de verão = erro, ambiguidade = primeira ocorrência | D7 do M0; evita conversões espalhadas; o Brasil não tem horário de verão hoje, mas o fuso é configurável. |
| D4 | Itens editados no formulário do edital, sincronizados por UUID (padrão dos contatos do M1) | Igual ao protótipo; menos rotas para isolar. |
| D5 | Gerais anexados por pivot `document_tender`; específicos por `documents.tender_id` | ADR-0006 (tabela única) + "anexar documentos gerais existentes" a vários editais. |
| D6 | Documentos e itens do edital sob a permissão **Editar** de Editais; download de geral exige Ver em Documentações | Fazem parte do edital; o geral continua controlado pelo seu módulo. |
| D7 | Alerta de validade pela **data local** da sessão; vencer no dia da sessão não alerta | Validade é data, não instante; evita alerta falso na virada do dia. |
| D8 | Exclusão do edital só sem resultado informado (e, no M5, sem empenho); FKs `restrict` como rede de segurança | ADR-0010: histórico de resultado/pós-venda não se apaga. |
| D9 | Abas/botões do M3–M5 aparecem só quando as rotas existirem | Mesmo padrão do D9 do M0; nada de link quebrado. |

## 8. Perguntas para o diretor de TI

| # | Pergunta | Padrão proposto se não houver resposta |
|---|---|---|
| P1 | O protótipo recusa sessão no passado. Isso impede cadastrar editais antigos (histórico) ao começar a usar o sistema. Bloquear mesmo assim? | Bloquear na criação e ao mudar a data (como o protótipo); editais antigos entram por seed/importação futura. |
| P2 | "Esclarecimento" é um campo de texto livre no edital (`tenders.clarification`, como na SPEC). O protótipo sugere uma lista com pergunta, resposta, data e anexo. | Texto livre no M2; lista estruturada depois do MVP (pede tabela nova). |
| P3 | "Impugnado" aparece como situação no protótipo, mas o ADR-0010 só deriva `won`/`partially_won`/`lost`. | Sem status novo: selo/aba "Impugnado" quando todos os itens estão `challenged` (status `lost`). |
| P4 | Edital precisa de ao menos 1 item para ser salvo? | Sim (mín. 1, máx. 300). |
| P5 | Colunas/estruturas fora da SPEC 4: `tenders.created_by`, `tender_items.number`, pivot `document_tender`, `quantity decimal(14,3)`, tipos `notice`/`proposal` em `DocumentType`. Atualizar a SPEC? | Sim, o diretor atualiza a SPEC 4 ao aceitar o plano. |
| P6 | Documentos e itens do edital usam a permissão "Editar" de **Editais**; baixar um documento geral anexado exige "Ver" em **Documentações**. | Como proposto (D6). |
| P7 | O formulário "Novo edital" não terá a seção "3. Documentos" funcional; documentos vão na aba Documentos depois de salvar. | Como proposto (evita upload junto com itens no mesmo formulário). |
| P8 | Se a empresa mudar o fuso, as sessões já cadastradas mantêm o **instante** (o horário exibido muda). | Mantém o instante. |
| P9 | Atraso de até ~1 min entre o horário da sessão e o "Pendente" (cron a cada minuto) é aceitável? Notificação por e-mail fica no M6? | Sim e sim. |
| P10 | Período padrão da lista "últimos 90 dias + futuras", com pendentes sempre visíveis mesmo mais antigos. | Como proposto. |
| P11 | Edital pendente **sem** resultado informado pode ser excluído (apaga itens e documentos específicos). | Pode (só "Excluir" de Editais; Operador padrão não tem). |

## Respostas do diretor de TI (28/11/2026)

| # | Resposta |
|---|---|
| P1 | **Diferente do padrão:** permitir sessão no passado, porque a empresa vai cadastrar editais em andamento e o histórico ao começar a usar o sistema. A tela mostra um aviso claro ("a data da sessão já passou; o edital entra como pendente de resultado") e exige confirmação; ao salvar, o edital nasce `pending`. Teste obrigatório desse caminho. |
| P2 | Aprovado: texto livre no M2; lista estruturada pós-MVP (backlog). |
| P3 | Aprovado: sem status novo; selo "Impugnado" quando todos os itens estão `challenged`. |
| P4 | Aprovado: mínimo 1, máximo 300 itens. |
| P5 | Aprovado; SPEC atualizada pelo diretor no aceite do plano. |
| P6 | Aprovado como proposto. |
| P7 | Aprovado: documentos na aba Documentos depois de salvar. |
| P8 | Aprovado: mantém o instante. |
| P9 | Aprovado: até ~1 min de atraso; e-mail no M6. |
| P10 | Aprovado como proposto. |
| P11 | Aprovado como proposto. |

## Implementação (28/11/2026, agentes `dev-backend` + `dev-frontend`)

Branch `m2-editais` (worktree `ehda-m2`), sobre o M1 ainda em revisão.

### O que foi feito

- **Banco:** migrations `2026_11_29_000001–000004` (`tenders`, `tender_items`, `document_tender`, FK `documents.tender_id`), reversíveis (`migrate:rollback --step=4` testado em SQLite).
- **Domínio:** enums `TenderStatus`/`TenderItemResult` (+ `DocumentType::Notice/Proposal`, com `DocumentType::general()` para o cadastro do M1); models `Tender`/`TenderItem` (`BelongsToCompany`, `HasPublicUuid`, `Auditable`, `GuardsDeletion`); `CompanyClock` (fuso, lacuna/ambiguidade de horário de verão); `TenderStatusResolver` (função pura da tabela 2.6) e `TenderStatusUpdater` (único ponto que grava `status`/`status_pending`, audita `tenders.status_changed` com `trigger`); `TenderService` (edital + itens por UUID, troca de números sem esbarrar no unique, itens travados), `TenderDocumentService`, `TenderDocumentAlerts` (data **local** da sessão).
- **Job (ADR-0004):** `ehda:refresh-tender-status`, a cada minuto antes do `queue:work`, empresa por empresa com `forCompany()`, trava + releitura, falha isolada por edital.
- **HTTP:** `routes/tenders.php` (15 rotas, `can:` + `authorize`, filhas com `scopeBindings`), `TenderPolicy`, Form Requests, controllers finos, export CSV, contador "pendentes" no menu.
- **Telas:** lista/fila (abas com contadores, faixa de pendentes, filtros Resultado/Órgão/Sessão + datas, linha pendente destacada), formulário (itens em Alpine, unidade do produto, aviso de sessão no passado), detalhe com resumo, Documentos (gaveta `<dialog>` para anexar gerais, envio de específico, alerta "antes da sessão"), Esclarecimentos. Componentes `tenders/status-badge|header|tabs`; classes CSS `pill-row`, `tabs`/`tab`, `row-pending`, `drawer-dialog`, `data-list`. Alpine: `tenderItems`, `sessionWarning`, `documentPicker`.
- **M1 (mudanças isoladas):** bloqueios de exclusão de órgão/produto/documento geral; colunas **Editais**/**Último edital** em Órgãos; aba **Específicas de editais** e coluna **Usado em N editais** em Documentações; `DeletionGuard::delete(..., beforeDelete)`; `DocumentStorage::forget()`; `Auditable` com `$auditInstants` (instantes em UTC ISO-8601); tabela 2.9 do M1 atualizada.
- **Seed:** A com os 11 editais do protótipo (3 pendentes, 3 agendados, 5 com resultado — PE 045 com 5 gerais e 2 específicos; PE 131 agendado com CND vencida, para o alerta); B com 1 futuro e 1 com sessão no passado (pendente).

### Desvios do plano (com motivo)

| Item | Desvio | Motivo |
|---|---|---|
| P1 | Sessão no passado é aceita com `confirm_past_session`; sem a confirmação, erro "A data da sessão já passou; o edital entra como pendente de resultado. Marque a confirmação para salvar." O aviso aparece ao digitar (Alpine) e o servidor decide o `pending`. | Resposta do diretor (prevalece sobre 3.3). |
| 2.3 | `document_tender.company_id` criado e gravado pelo serviço. | SPEC 4 (atualizada no aceite) lista a coluna; defesa extra. |
| 2.5 | `TenderStatus::Scheduled` usa o token `neutral` (não há token `info`); "Impugnado" usa `badge-danger`. | Tokens existentes; D10. |
| 2.9 | O seed calcula o status com o `TenderStatusResolver` (mesma regra do updater) sem passar pelo `TenderStatusUpdater`. | O teste do M1 exige seed sem auditoria; o updater audita. |
| 3.3 | `items.*` com chaves fora de `uuid,number,product,quantity,unit` (ex.: `result`) é recusado (validação), não ignorado. | Mesmo padrão `array:` dos contatos do M1. Campos fora dos itens são ignorados. |
| 3.2 | Datas `De`/`Até` preenchidas sem escolher período valem como "Personalizado". | Evita filtro ignorado em silêncio. |
| 4 | Esclarecimento com `whitespace-pre-line` em vez de `nl2br(e())`. | O teste de layout proíbe `{!! !!}`; o efeito é o mesmo, sempre escapado. |
| 4 | Badge e faixa "antes da sessão" só com edital `scheduled` (também na tabela). | Plano 5.6 ("alerta e faixa só enquanto scheduled"). |
| — | Dashboard (`Main`) sem cartão/fila de pendentes. | _Superado em 02/01/2027:_ o painel (`DashboardData`) tem cartão de pendentes. A fila também está na lista de Editais. |
| — | `NavigationTest` e um teste do M1 (`tender_id` inexistente) ajustados. | O M2 acende Editais e cria a FK de `documents.tender_id`. |

### Resultado da verificação nesta sessão

- `php artisan test`: **730 testes** verdes (M2: `Tenders/*`, `TendersIsolationTest`, `TendersPermissionTest`, `CompanyClockTest`, `TenderStatusResolverTest`, acréscimos em arquitetura, seed e navegação); `vendor/bin/pint --test` ok; `npx vitest run` 12 testes; `npm run build` ok (sem pacote novo).
- `migrate:fresh --seed` → `migrate:rollback --step=4` → `migrate` → `db:seed` sem erro.
- Job manual: com uma sessão agendada vencida → "Editais marcados como pendentes: 1"; repetido → 0; `schedule:list` mostra o comando a cada minuto antes do `queue:work`.
- Chrome headless (Playwright) em 390/768/1440 px: lista, novo/editar, detalhe, Documentos (com gaveta), Esclarecimentos, Órgãos e Documentações — sem rolagem horizontal, alvos ≥ 44 px abaixo de 1024, sem erro de console/CSP; aviso de sessão no passado, numeração de itens e unidade automática conferidos.

### Rebase sobre o M1 aceito (29/11/2026)

`git rebase master` (M1 aceito, `31b93aa`; depois reaplicado sobre `57653ee`, só docs do M3/M4) dos 15 commits do M2; conflitos resolvidos preservando os dois lados.

- **Conflitos:** `DeletionGuard::delete($model, $afterDelete, $beforeDelete)` — M1 (S-04) e M2 chegaram à mesma assinatura; só o comentário foi unificado, chamadores sem mudança. `documents/index` — rodapé com contagem da aba (geral/específica) **e** espaço usado/cota do M1. `public/build` regerado.
- **Cota e trava (SEC1-02, S-01):** `DocumentStorage::createWithQuota()` (conferência rápida + reconferência dentro da transação com a empresa travada) é usado por `create()` (M1) e por `TenderDocumentService::upload()` — específicos de edital contam na cota. `forget()` do M2 mantido.
- **Limitadores nomeados:** `tenders.export` → `throttle:exports`; `tenders.documents.store` → `document-uploads`; `tenders.documents.download` → `downloads`. Filhas já tinham `scopeBindings()` (SEC1-07, teste novo).
- **"Negar Ver" de outros módulos (SEC1-01, R-01):** sem Ver em **Órgãos**: lista, detalhe, cabeçalho e formulário sem nome/UASG; filtro escondido e `public_body` descartado de query/form/JSON (`TenderIndexRequest` com `ForgetsInput` + segunda defesa em `filters()`); busca não alcança o órgão; CSV sem as colunas Órgão/UASG; na edição o órgão salvo é mantido, na criação erro "é preciso Ver em Órgãos". Sem Ver em **Produtos**: itens mostram "Produto oculto"; `items.*.product` descartado e item existente mantém o produto salvo; item novo → erro; sem "Adicionar item". Sem Ver em **Documentações**: a aba Documentos mostra só a contagem dos gerais (sem nome/validade), anexar **e desvincular** → 403 — **substitui o P6** (que mostrava nome e validade). Em Órgãos (tela do M1 alterada pelo M2), "Último edital" só com Ver em Editais (a contagem fica, como "Fornec." no M1).
- **Testes:** `tests/Feature/Security/TendersCrossModuleTest.php` (17); `TendersPermissionTest` (desvincular exige Ver em Documentações); `M01IsolationQaTest` passa a varrer as rotas com `{tender}`; `M01DocumentsQaTest` usa edital real (FK `documents.tender_id`).
- **Verificação:** `php artisan test` 903 verdes; `pint --test` ok; `npx vitest run` 12; `npm run build` ok; `migrate:fresh --seed` → `migrate:rollback --step=4` → `migrate` → `db:seed` ok; `ehda:refresh-tender-status` → 1 e depois 0. Chrome headless 390/768/1440 (admin e Gerente com Ver negado em Órgãos/Produtos/Documentações): editais (lista, pendentes, novo, detalhe, editar, Documentos, Esclarecimentos), Órgãos e Documentações (duas abas) — sem rolagem horizontal, alvos ≥ 44 px, sem erro de console (só os 403 esperados), sem órgão/produto vazando.

### Pendências

| Item | Onde |
|---|---|
| Em **MySQL**: FKs `restrict` novas, `DISTINCT` + `lockForUpdate` do job, `orderByRaw` da fila, `migrate:rollback --step=4`. | `hostinger-dev` |
| Tela de resultado por item, aba Resultado/Pós-venda, bloqueio por empenho. | M5 |
| Cartão de pendentes no dashboard e e-mail. _Status em 02/01/2027:_ cartão feito; e-mail feito no A03 e Web Push no ADR-0021. | Concluído |
| Fluxo ADR-0015: `qa`, `seguranca`, `revisor`. | Próximo passo |

### Decisão do Jef (30/11/2026) — Documentações sem "Ver"

Aceita a versão mais restrita implementada no rebase: sem "Ver" em Documentações, a aba de documentos do edital mostra só a **contagem** de documentos gerais anexados; anexar e desvincular respondem 403. Substitui a resposta P6 do diretor (que mostrava nome e validade).

## Aceite do diretor de TI (02/12/2026)

**Status: Aceito.** Primeiro módulo no processo enxuto (ADR-0015 revisado em 02/12): implementação → revisão única com Sonnet (`M02-revisao.md`, aprovado sem achados alto/médio) → aceite, sem rodada de correção.

- Verificado: 903 testes verdes, Pint limpo, job idempotente, rollback das migrations do M2.
- Backlog: REV2-01 (contagem de editais visível sem "Ver" em Editais, coerente com o padrão de contagens do M1 — reavaliar no M6), REV2-02 (job com uma consulta por empresa — otimizar se o número de empresas crescer), REV2-03 (teste de arredondamento de quantidade em item travado — incluir no M5, que mexe nos itens).
- Pendências no ambiente do Jef: FKs novas e rollback em MySQL no `hostinger-dev`; cron do `schedule:run` no Hostinger.
