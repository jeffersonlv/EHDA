# M01 — Cadastros · Revisão de código

- **Agente:** `revisor` (ADR-0015). A revisão é independente: não escrevi o código revisado.
- **Data:** 2026-11-28 · **Objeto:** repositório em `4a4b8d2` (M1 depois das correções de QA e segurança). Revisei em detalhe a diferença `8060589..4a4b8d2` (as correções). O restante do M1 (`84e3ece..0496968`) conferi contra o plano. Os commits de documentação do diretor (`17da47e`, `4e03cdd`, planos M2/M3) ficaram fora.
- **Referências:** `CLAUDE.md`, `SPEC.md`, ADR-0003, ADR-0005, ADR-0006, ADR-0009, ADR-0012, ADR-0013, ADR-0014 (todos aceitos; nenhum ADR em "Proposta" é usado), `docs/modulos/M01-cadastros.md`, `M01-qa.md`, `M01-seguranca.md`.

## Veredito

**Mudanças necessárias** (1 item pequeno, R-01). O resto está aprovado. Depois que o R-01 for corrigido e tiver teste, o M1 pode ser consolidado sem nova rodada completa de revisão; basta o revisor conferir o diff da correção.

## Comandos executados

| Comando | Resultado |
|---|---|
| `php artisan test` | 683 testes, 6632 asserções, verde, nenhum `skip` |
| `vendor/bin/pint --test` | limpo |
| `npx vitest run` | 9 testes, verde |
| `npm run build` | ok; gerou exatamente os arquivos commitados (`app-B_OMMDOa.css`, `app-YANw5-AR.js`), sem diferença no Git. Confirma a correção do QA1-05 |
| `migrate:fresh --seed` → `migrate:rollback --step=7` → `migrate` (SQLite, base em `/tmp`) | ok |
| `grep withoutGlobalScope\|forCompany(` em `app/`, `database/`, `routes/` | nenhum `withoutGlobalScope` novo no M1 (só os do M0 em `Role`/`User`/`DefaultRoles`). `forCompany()` aparece em `DocumentStorage::usedBytes()` e no `CadastrosSeeder` |
| Teste descartável (não commitado) de `GET /suppliers/export` com corpo JSON `{"product": uuid}` | confirma o R-01 |

## Mudanças obrigatórias

### R-01 — Com o filtro enviado no corpo JSON, `SupplierIndexRequest` não o descarta (correção do SEC1-01 incompleta)

- **Onde:** `app/Http/Requests/Lists/SupplierIndexRequest.php:14-19`.
- **Problema:** sem "Ver" em Produtos, o `prepareForValidation()` só tira `segment`/`product` de `$this->query`. Numa requisição com `Content-Type: application/json`, porém, o Laravel monta os dados de validação a partir do corpo JSON (`getInputSource()`), além da query string. Conferido com um teste descartável: um usuário com `suppliers.view` + `export` e sem `products.view` envia `GET /suppliers/export` com o corpo `{"product": "<uuid>"}`. O filtro é aplicado, o CSV traz só o fornecedor vinculado e a auditoria grava o filtro. Quem conhece o UUID de um produto (ou de um segmento) descobre quais fornecedores o oferecem, embora o próprio módulo não deixe ver produtos. O impacto é baixo: só dentro da mesma empresa e exige o UUID. Mesmo assim, é exatamente o caso que o SEC1-01 mandou fechar, e o teste novo (`SupplierTest` "ignores segment and product filters…") só cobre a query string.
- **Correção:** descartar os dois campos de qualquer origem. Uma opção é `$this->merge(['segment' => null, 'product' => null])` no `prepareForValidation()` (o `filters()` já remove valores nulos). Outra é sobrescrever `filters()` em `SupplierIndexRequest` e tirar as chaves depois da validação. Acrescentar ao `SupplierTest` (ou ao `M01SecurityReviewTest`) o mesmo cenário com corpo JSON (`$this->call('GET', …, content: json_encode([...]))` com `CONTENT_TYPE: application/json`), na lista e no export, conferindo também `meta.filters === []`.

## Verificação dos achados de QA e segurança

Os testes dos revisores só perderam o `->skip(...)` (`git diff 8060589..HEAD -- tests/Feature/QA tests/Feature/Security`: 7 linhas de `skip` e um `use App\Models\Segment;` sem uso removido). Nenhuma asserção foi removida ou afrouxada. O dev acrescentou testes próprios em `DocumentTest`, `ProductTest` e `SupplierTest`; a asserção antiga do "+N" no `ProductTest` mudou para refletir o novo HTML e continua exigindo os nomes.

| Achado | Correção no código | Situação |
|---|---|---|
| QA1-01 / SEC1-01 | `ProductController`: coluna "Fornecedores" (lista e CSV) só com `Module::Suppliers`; sem essa permissão, a relação nem é carregada. `SupplierController@export`: "Produtos vinculados" só com `Module::Products`. `SupplierIndexRequest` descarta `segment`/`product` | Corrigido na tela e no CSV; **filtros incompletos (R-01)** |
| QA1-02 | Limiters nomeados `exports`, `downloads` e `document-uploads` em `AppServiceProvider` (chave `md5(nome + usuário)` no `ThrottleRequests`), com valores em `config/ehda.php → rate_limits`; as 4 rotas `/export` usam `throttle:exports` | Corrigido |
| SEC1-02 | `throttle:document-uploads` (20/min) em `documents.store` e `documents.update`. Cota por empresa `ehda.documents.company_quota_mb` (500 MB) em `DocumentStorage::ensureQuota()`, que desconta o arquivo substituído; mensagem em `lang/pt_BR/documents.php`; "Espaço usado" na lista | Corrigido (ver S-01) |
| SEC1-04 | `DocumentStorage::update()` grava dados e arquivo numa só transação, com `lockForUpdate`; o caminho antigo é lido com a trava e apagado em `DB::afterCommit`; se a transação falhar, o arquivo novo é apagado. Também resolve a observação do QA sobre `update()` e `replace()` em transações separadas. O resto (órfão na criação) foi aceito para o M8 | Corrigido |
| QA1-03 | `.cell-actions` com `nowrap` e `w-px` em ≥ 1024; `cell-main`/`cell-wide` com largura mínima; "+N" virou selo visível, com os nomes em `sr-only`/`title`; no card (< 1024) aparecem todos os nomes | Corrigido (visual conferido pelo dev; não repeti no navegador) |
| QA1-04 | `overflow-wrap:anywhere` em `.rtable td`, `.page-title`, `.page-subtitle` e no caminho do fornecedor | Corrigido (idem) |
| QA1-05 | `storage/framework/views` saiu do `content` do Tailwind | Corrigido (build reproduzível conferido) |

## Aderência ao plano e aos ADRs

- **ADR-0003 (isolamento):**
  - Todos os models do M1 usam `BelongsToCompany` + `HasPublicUuid`, com `company_id` fora do `$fillable`.
  - As regras `unique`/`exists` usam `user()->company_id`, e os serviços resolvem os UUIDs de novo com o escopo, recusando quando a contagem não bate.
  - `Document::resolveRouteBinding` resolve só documentos gerais da empresa.
  - Os arquivos ficam em `companies/{uuid}/documents/{uuid4}.pdf`, no disco privado, e `insideCompanyFolder()` barra caminho adulterado.
  - Regressão M-01 do M0: não houve. `scopeForCompany()` continua somando o filtro com usuário logado. O único uso novo em `app/` é `DocumentStorage::usedBytes($company)`, chamado sempre com a empresa do próprio documento ou do usuário. Logado, o escopo global continua valendo; um `forCompany()` de outra empresa daria 0, nunca vazamento. O seeder usa `forCompany()` sem usuário, que é o caminho previsto.
  - Nenhum `withoutGlobalScope` novo.
- **ADR-0006:** tabela única `documents`; `tender_id` nulo, fora do `$fillable` e sem FK, como planejado; FK no M2. A cota soma os documentos gerais e os de edital, o que está certo para o M2.
- **ADR-0012 e "Negar Ver":** toda rota tem `->can()` e o controller chama `authorize()`. "Negar Ver" fecha o módulo inteiro, inclusive export e download (testes do QA e da segurança). A regra "dado de outro módulo depende do Ver daquele módulo" agora vale para formulários, lista e CSV (falta só o R-01) e foi registrada para os próximos módulos.
- **Desvios Y1–Y11:** todos aceitáveis. O Y1 (`suppliers.active`) já está na SPEC 4. O Y4 (sincronizar só quando a seção vem no formulário) é uma decisão boa e segura. O Y10 mexe em arquivos do M0 sem enfraquecer testes.
- **Riscos aceitos** (SEC1-03, resto do SEC1-04, SEC1-05, SEC1-06, SEC1-07): coerentes e com módulo de destino. O SEC1-07 (`scopeBindings()`) precisa constar no aceite do M2.

## Qualidade

- O código segue o padrão Laravel, do Photo Party e do M0:
  - controllers finos;
  - Form Requests (com o Y2 diminuindo duplicação);
  - policies que só definem `module()`;
  - serviços para transações e arquivos;
  - trait `Auditable` com redação de telefone e e-mail.
- Nomes claros; comentários de negócio em pt_BR, com o ID do achado onde houve correção.
- Migrations: 7 novas, todas com `down()` (`dropIfExists`); rollback ok.
- Transações e travas: `DeletionGuard`, `SupplierService::save` e `DocumentStorage::update` usam `lockForUpdate` dentro de `DB::transaction`. Arquivos são apagados depois do commit (ver S-01 sobre a cota).
- Textos em `lang/pt_BR/*` (nenhum texto fixo nas views do M1); `TranslationKeysTest` verde.
- Sem segredos: `EHDA_DOCUMENTS_QUOTA_MB` tem padrão e nenhum valor sensível.

## Sugestões não bloqueantes

| # | Sugestão | Onde |
|---|---|---|
| S-01 | A cota é conferida fora da transação, sem trava (TOCTOU). Envios simultâneos podem passar um pouco do teto; o throttle de 20/min por usuário limita o excesso. Se precisar ser rígido, conferir dentro da transação com trava na linha da empresa. | `app/Services/Documents/DocumentStorage.php:39,89,153-160` |
| S-02 | `throttle:document-uploads` também conta edições sem arquivo (`PUT` só com nome/validade). Isso é aceitável, mas o nome engana; considerar aplicar só quando houver arquivo, ou renomear para `document-writes`. | `routes/documents.php:20` |
| S-03 | Linha do CSV com `false` como sentinela + `array_filter`: frágil se um dia um valor booleano entrar na linha. Preferir montar a linha por um mapa coluna → valor e filtrar pelas mesmas chaves do cabeçalho. | `app/Http/Controllers/ProductController.php:65-73`, `SupplierController.php:62-73` |
| S-04 | Excluir fornecedor apaga os contatos por FK `cascade`, sem `supplier_contacts.deleted` na auditoria (o plano 3.5 lista essa ação). Fica só `suppliers.deleted`. Avaliar apagar os contatos pelo Eloquent dentro do `DeletionGuard` (`$afterDelete`/antes do delete) ou registrar a quantidade no `meta`. | `app/Services/Suppliers/SupplierService.php:52-55` |
| S-05 | Regras CSS duplicadas no bloco do tablet: `.rtable-wide .cell-actions > div` aparece duas vezes seguidas (`flex-wrap` e `justify-start`). Juntar numa só. | `resources/css/app.css:151-152` |
| S-06 | `ProductController::canSeeSuppliers()`/`SupplierController::canSeeProducts()` e `SupplierIndexRequest` repetem `app(PermissionResolver::class)->allows(user, Module::X)`. Com mais módulos cruzados no M2/M3, um helper (`User::canView(Module)` ou diretiva já existente) evitaria divergência. | controllers citados, `SupplierIndexRequest.php:16` |
| S-07 | Como no M0 (S-08), o `revisor.md` pede o registro na seção "Revisão" do `M01-cadastros.md`. Sugiro um link de uma linha para este arquivo na consolidação. | `docs/modulos/M01-cadastros.md` |

## Mensagens de commit propostas (repositório oficial)

Para consolidar o M1 em poucos commits lógicos, depois do R-01. Os testes funcionais e unitários vão junto com o código que cobrem. As suítes transversais (isolamento, arquitetura, QA e segurança) ficam no commit 5. Os commits de plano e respostas do diretor (`0110657`, `14e7ab3`) ficam como estão.

1. `Add registration tables, models and support classes`
   Seven reversible migrations (public bodies, segments, products, suppliers, supplier contacts, product–supplier pivot, documents), models with company isolation, public UUIDs and automatic audit with redaction, `GuardsDeletion` and `DeletionGuard`, `Search`, `CsvExporter` with formula neutralisation, `PdfFile` rule, document status in the company time zone, factories (ADR-0003, ADR-0005, ADR-0006).
2. `Add registration routes, controllers, requests, policies and services`
   Company-scoped routes with `can:` and controller authorisation, per-module policies, `SupplierService` (contacts with exactly one primary, product links), `ProductService`, `DocumentStorage` (private PDFs, transactional replace with row lock, per-company quota, attachment-only download), named rate limiters for exports, downloads and uploads, cross-module data shown only with View on that module (ADR-0012).
3. `Add registration screens and navigation`
   Public bodies, products and segments, suppliers with contacts, documents with expiry badges and menu counter; responsive tables that become cards, long-text wrapping, sticky save bar, Alpine CSP components, pt-BR translations (ADR-0009).
4. `Seed demo registrations for companies A and B`
5. `Add isolation, permission, upload, CSV, audit and architecture tests for registrations`
   Including the QA and security regression suites for M1.
6. `Document M1 implementation, QA, security and code review`

Todos terminam com as linhas de atribuição exigidas pelo repositório.
