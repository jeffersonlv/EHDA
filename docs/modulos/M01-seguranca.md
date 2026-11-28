# M01 — Revisão de segurança (Cadastros)

- **Revisor:** agente `seguranca` (ADR-0015). A revisão é independente: não escrevi o código revisado.
- **Data:** 2026-11-28 · **Objeto:** commits do M1 de `ehda-dev` entre `84e3ece` (Accept M0) e `0496968`. Plano e desvios Y1..Y11 em `docs/modulos/M01-cadastros.md`.
- **Referências:** `CLAUDE.md`, `SPEC.md` seção 7, ADR-0003, ADR-0006, ADR-0012, ADR-0014 e `docs/modulos/M00-seguranca.md`, com os riscos já aceitos no M0.
- **Provas de conceito:** `tests/Feature/Security/M01SecurityReviewTest.php`. Os testes descrevem o comportamento **seguro**. Os que falham por causa de um achado estão marcados com `->skip('SEC1-NN')`; removam o skip junto com a correção. Rodei esses testes sem o skip e confirmei que falham (3 de 3). Os demais (13, sem skip) confirmam itens verificados como OK.

## Conclusão

**Aprovado com ressalvas.**

Não há achado alto nem médio. O isolamento entre empresas, o upload e o download, o CSV, o mass assignment e a auditoria estão corretos. Restam dois achados baixos e cinco informativos. Sugiro corrigir o SEC1-01 junto com o M2, porque a regra do Y4/Y8 ("sem Ver no outro módulo, não mostra") precisa valer antes de surgirem mais telas cruzadas, como edital × órgão × produto.

| Severidade | Quantidade | IDs |
|---|---|---|
| Alta | 0 | — |
| Média | 0 | — |
| Baixa | 2 | SEC1-01, SEC1-02 |
| Informativa | 5 | SEC1-03 a SEC1-07 |

## Método

1. Li todo o diff do M1 em `app/`, `routes/`, `bootstrap/app.php`, `config/`, migrations, factories, seeders, `resources/views`, `resources/js/components.js` e `lang/`, contra o OWASP Top 10:2025 e o modelo de ameaças do M0: empresa A × B; Admin × Gerente × Operador × perfil sem permissões × ajustes individuais ("Negar Ver"); admin da plataforma; visitante.
2. Suíte: `php artisan test` deu **582 verdes e 3 pulados** (os `SEC1-01` ×2 e `SEC1-02`). Esse número inclui os testes do QA que ainda não estavam commitados no momento da execução.
3. Servidor real numa cópia do repositório, com banco SQLite próprio e seed: `APP_ENV=production`, `APP_DEBUG=false`, `php -d expose_php=On -S`. Usei `curl` com sessão de `a1@empresa-a.test` e `b1@empresa-b.test` para:
   - download e exportação (headers);
   - download de documento da A pela B;
   - visitante anônimo;
   - `..%2f` no parâmetro;
   - upload de um PDF poliglota (`%PDF-` + `<script>`) com MIME do cliente `text/html` e nome `a";x="1<svg onload=alert(1)>.pdf`, mais `name` com `<img onerror>`;
   - lista e CSV desse documento.
4. `composer audit --locked` e `npm audit` (o M1 não alterou `composer.lock` nem `package-lock.json`).
5. Busquei `{!! !!}`, `innerHTML`/`x-html`, consultas cruas e `whereRaw`/`orderByRaw` com dado externo.

## Achados

### SEC1-01 — Nome de fornecedor e de produto aparece para quem tem "Ver" negado no outro módulo · Baixa · A01

- **Onde:**
  - `app/Http/Controllers/ProductController.php:36,63,123` e `resources/views/products/index.blade.php:110-134`: coluna "Fornec." com os nomes e "+N" com os demais no `title`; coluna "Fornecedores" no CSV de produtos.
  - `app/Http/Controllers/SupplierController.php:64`: coluna "Produtos vinculados" no CSV de fornecedores.
  - Secundário: `app/Models/Supplier.php:113-122` aceita `?segment=` e `?product=` mesmo sem "Ver" em Produtos (o Y8 só esconde o filtro na tela).
- **Cenário:** a empresa nega "Ver Fornecedores" a um Gerente (ajuste individual, ADR-0012), por exemplo para não expor a carteira de fornecedores. Mesmo assim ele vê o nome de todos os fornecedores vinculados em `/products` e baixa a lista completa por `GET /products/export`. No sentido inverso, quem tem "Ver Produtos" negado baixa todos os nomes de produto em `GET /suppliers/export`, embora a tela do fornecedor já os esconda corretamente (`suppliers/show.blade.php:110`). O próprio código segue a regra "sem Ver no outro módulo, não mostra" (Y4, Y8, `canSeeSuppliers`/`canSeeProducts` nos formulários), mas a lista e os CSVs não seguem. O impacto se limita a nomes dentro da mesma empresa; não há vazamento entre empresas.
- **Prova:** `SEC1-01: does not show supplier names in the product list or CSV to a user denied View on suppliers` e `SEC1-01: does not export product names in the supplier CSV to a user denied View on products`.
- **Correção:**
  - **Produtos:** carregar `suppliers` e mostrar as colunas "Fornec."/"Fornecedores" (lista e CSV) só quando `PermissionResolver::allows($user, Module::Suppliers)`. Sem essa permissão, mostrar apenas a contagem, ou nada.
  - **Fornecedores:** fazer o mesmo com "Produtos vinculados" no CSV usando `Module::Products`.
  - **Filtros:** ignorar `segment`/`product` no `SupplierIndexRequest` sem "Ver" em Produtos.
  - **Segmentos:** os chips de segmento continuam (decisão Y8).
  - **Regra geral:** registrar no plano do M2 que colunas de outro módulo dependem do "Ver" daquele módulo.

### SEC1-02 — Upload e substituição de PDF sem limite de taxa nem cota por empresa · Baixa · A06 (design) / disponibilidade

- **Onde:** `routes/documents.php:16` (`documents.store`) e `:19` (`documents.update`) não têm `throttle`. `App\Services\Documents\DocumentStorage::store()` não tem cota.
- **Cenário:** um usuário com "Criar documentos" (o Operador padrão tem) pode, com um script e a própria sessão, enviar PDFs de 10 MB sem parar. Cada `POST` grava 10 MB em `storage/app/private`. A cota de disco do Hostinger é compartilhada por todas as empresas e pelo banco (ADR-0014): ao esgotá-la, o sistema para para todos (sessões no banco, logs, novos uploads). O download (`throttle:60,1`) e a exportação (`throttle:10,1`) têm limite; o upload, que é a operação mais cara, não tem. O ataque exige uma conta autenticada, mas uma única conta comprometida ou mal-intencionada basta.
- **Prova:** `SEC1-02: rate-limits document uploads and replacements`.
- **Correção:**
  - `->middleware('throttle:20,1')` (ou um limiter nomeado `uploads` por usuário) em `store` e `update`.
  - Opcional, para o M6: soma de `documents.size` por empresa com um teto configurável em `config/ehda.php` (ex.: 2 GB), conferido no `DocumentRequest`/`DocumentStorage` antes de gravar, com mensagem clara.
  - O mesmo vale para todo upload futuro (M2: edital/anexos).

### SEC1-03 — Seletores carregam todos os produtos/fornecedores da empresa · Informativa · disponibilidade (ADR-0014)

- **Onde:** `SupplierController.php:38` (todos os produtos para o filtro), `:143` (todos os produtos com o segmento no formulário); `ProductController.php:139` (todos os fornecedores).
- **Cenário:** isso não afeta outras empresas (o escopo está aplicado), mas uma empresa com milhares de produtos gera páginas pesadas, e a memória do PHP compartilhado é limitada.
- **Correção:** limitar (`limit(500)`) ou trocar por uma busca paginada (endpoint JSON com `q`) quando o catálogo crescer. Pode ficar para depois do M2.

### SEC1-04 — Arquivos órfãos possíveis · Informativa · A06

- **Onde:** `DocumentStorage::create()`/`replace()` (`app/Services/Documents/DocumentStorage.php:36-100`).
- **Cenário:** o arquivo é gravado antes da transação. Se o processo morrer entre a gravação e o commit (timeout do PHP, queda), ou se houver duas substituições concorrentes do mesmo documento (as duas leem o `path` antigo sem trava), sobra um PDF sem linha no banco. Não há exposição: o arquivo continua privado e só se alcança por `path` gravado no banco. Só ocupa disco (relacionado ao SEC1-02).
- **Correção:** `lockForUpdate()` no documento em `replace()` e um comando agendado semanal que apague arquivos de `companies/*/documents/` sem linha correspondente e com mais de 24 h.

### SEC1-05 — PDF poliglota é aceito (esperado) · Informativa · A05

- **Cenário:** testado com o servidor. Um arquivo `%PDF-1.4\n<html><script>…` passa no `finfo` (`application/pdf`) e na assinatura `%PDF-`, mesmo com MIME do cliente `text/html`. Hoje isso **não é explorável**: a resposta sai sempre com `Content-Disposition: attachment`, `Content-Type: application/pdf`, `nosniff`, CSP `default-src 'self'` e `Cache-Control: no-store, private`. O nome hostil sai entre aspas e codificado em `filename*`. O risco aparece se alguém, no futuro, servir PDF `inline` (visualizador embutido) ou trocar o `Content-Type` pelo `mimeType()` do disco.
- **Correção:** registrar como regra do projeto que documentos são **sempre `attachment`**, e incluir um teste de arquitetura ou funcional que falhe se a resposta de download tiver `inline`. Antivírus (ClamAV) não está disponível no Hostinger compartilhado; ficaria como risco aceito.

### SEC1-06 — Nome de contato (dado pessoal) fica na auditoria sem prazo · Informativa · A09 / LGPD

- **Onde:** `app/Models/Concerns/Auditable.php:22,32`: `supplier_contacts.created` grava `meta.attributes.name`; `supplier_contacts.deleted` grava `meta.name`.
- **Cenário:** telefone, celular e e-mail estão corretamente redigidos (prova verde: nenhum aparece em `audit_logs` ao criar, editar, excluir ou exportar). Já o nome da pessoa do fornecedor fica em `audit_logs` para sempre, mesmo depois que o contato é excluído. O IP é anonimizado em 90 dias; o `meta`, não. É coerente com o plano (3.5 só proíbe telefone e e-mail), mas é dado pessoal de terceiro.
- **Correção:** decisão do diretor. Uma opção é aceitar o risco (registro legítimo de quem alterou o quê). A outra é registrar só o UUID do contato e anonimizar `meta.name` de `supplier_contacts.*` junto com o IP (`ehda:anonymize-audit-ips`).

### SEC1-07 — Sem rotas aninhadas no M1; `scopeBindings()` será obrigatório no M2 · Informativa · A01

- **Cenário:** contatos não têm rota própria (D1). O único caminho para `fornecedor/{a}/contato/{b}` é o campo `contacts[*][uuid]`, que está protegido duas vezes. Uma é `Rule::exists('supplier_contacts','uuid')->where('supplier_id', …)` no `SupplierRequest.php:110`. A outra é `$existing->get($uuid)` no `SupplierService.php:82`. As provas confirmam que contato de outro fornecedor da mesma empresa e contato de outra empresa são recusados, e que chaves extras na linha (`is_primary`, `supplier_id`, `company_id`) dão erro por causa de `array:uuid,name,phone,mobile,email`. O M2 terá rotas como `/tenders/{tender}/documents/{document}`.
- **Correção:** no plano do M2, exigir `Route::scopeBindings()` (comentário já presente em `routes/web.php`) e um teste A × A' (filho de outro pai da mesma empresa → 404) para cada rota aninhada.

## Verificado e OK

**Controle de acesso e multi-empresa (A01)**
- As 34 rotas do M1 estão em `auth` + `company`, com `->can()` na rota **e** `$this->authorize()` no controller. Binding por UUID com o escopo global: registro de outra empresa → 404 antes da policy, inclusive para perfil sem nenhuma permissão (prova verde). Admin da plataforma → 404. Visitante → 302 para `/login`, inclusive no download (`curl`).
- `Document::resolveRouteBinding` resolve só documentos gerais da empresa. Download, edição, substituição e exclusão de documento da B pela A → 404, e o arquivo e o `path` da B ficam intactos (prova verde + `curl`).
- "Negar Ver" fecha o módulo mesmo com Exportar/Editar liberados por ajuste: exportação, download e `PUT` → 403 (prova verde). A interpretação restritiva do X4 vale no M1.
- Segmento, `supplier_uuids[]` e `product_uuids[]` são validados com `exists … where company_id` **e** resolvidos de novo com o escopo nos serviços (contagem resolvida ≠ enviada → `ValidationException`). Nenhum par cruzado chega a `product_supplier` (prova verde, inclusive com um UUID válido da A misturado a um da B).
- Filtros com UUID de outra empresa (`?segment=`, `?product=`) só retornam lista vazia; as subconsultas `Segment::query()`/`whereHas('products')` também passam pelo escopo.

**Mass assignment**
- `company_id` fica fora de todo `$fillable` (a trait o remove).
- `segment_id`, `supplier_id`, `is_primary`, `path`, `original_name`, `size` e `tender_id` também ficam fora do `$fillable` e são gravados só pelos serviços.
- Os serviços usam `array_intersect_key` sobre os dados validados.
- `active` do fornecedor é removido na criação e exige `update` na edição.
- `company_id`/`segment_id` no corpo são ignorados (prova verde); `path`/`tender_id`/`size`/`original_name` também (teste do dev).

**Upload e download (A05/A06)**
- `PdfFile` confere `isValid()`, 0 < tamanho ≤ 10 MB, extensão `.pdf`, `finfo` = `application/pdf` e os bytes `%PDF-`. Além disso, `mimetypes`/`extensions`/`max` do Laravel. O MIME e o nome do cliente não decidem nada.
- Nome físico `{uuid4}.pdf` em `companies/{uuid da empresa}/documents/` no disco `local` (`storage/app/private`, `serve=false`). Nada vai para `public/` nem para `storage/app/public`. `insideCompanyFolder()` recusa `path` adulterado (outra empresa, `..`, subpasta).
- `original_name` passa por `basename`, perde `\`, `/`, `"`, `\p{Cc}` e `\p{Cf}` (inclusive RTL override) e fica com até 190 caracteres. CRLF no nome não vira header (prova verde).
- Headers reais (`curl`, produção) no download: `Content-Type: application/pdf`, `Content-Disposition: attachment; filename=…; filename*=utf-8''…`, `Content-Length`, `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff`, CSP completa, HSTS, `X-Frame-Options: DENY`, sem `X-Powered-By` (mesmo com `expose_php=On`), `X-RateLimit-Limit: 60`.

**Exportação CSV (A05/A01/A09)**
- Mesmo `filter()` e mesmo escopo da lista; permissão `export` na rota e no controller; `throttle:10,1`. Auditoria `*.exported` com `filters` e `rows`.
- Fórmulas neutralizadas (`=`, `+`, `-`, `@`, tab, CR, mesmo depois de espaços) em todas as colunas de texto livre: razão social, especificação e nome do arquivo (prova verde com `=cmd|…`, `@SUM`, `+evil.pdf`). `fputcsv` com `;` e escape vazio. BOM UTF-8.
- Headers (`curl`): `text/csv; charset=UTF-8`, `attachment`, `no-store, private`, `nosniff`.
- Colunas sensíveis: o CSV de fornecedores traz telefone, celular e e-mail do contato principal, o que está previsto no plano e exige "Exportar". Nenhum CSV traz IDs internos, `path` ou `company_id`. Exceção: SEC1-01.

**Injeção e XSS (A05)**
- Nenhum `{!! !!}` nas views. JS só usa `textContent`/`setAttribute`/`dataset` (sem `innerHTML`/`x-html`).
- `<img onerror>`/`<svg onload>` em nome de produto, especificação, razão social, nome e arquivo de documento aparecem escapados em listas, formulários e no texto de confirmação de exclusão (prova verde + `curl`).
- Busca: `LIKE ? ESCAPE '!'` com binding. `%`, `_` e `!` são escapados; colunas vêm do código. `' OR 1=1 --` só não encontra nada. `orderByRaw('valid_until is null')` é constante. A busca por CNPJ só usa `[0-9A-Z]` normalizado.

**Validação e DoS**
- Listas: `paginate(20)` e `q` ≤ 100.
- Campos com `max` coerente com as colunas; descrição ≤ 5.000 e especificação ≤ 20.000.
- Limites de quantidade: até 20 contatos, 200 `product_uuids` e 100 `supplier_uuids`, com `distinct`.
- UASG: `^\d{6}$` depois de `trim`.
- Uma linha de contato que não é array dá erro de validação.

**Auditoria (A09)**
- `created`/`updated`/`deleted` em todos os models. `*_synced` registra UUIDs e `file_replaced` registra nome e tamanho, sem `path`. `downloaded` e `delete_blocked` também são auditados.
- Telefone, celular e e-mail de contatos nunca aparecem em `audit_logs`, em nenhum evento, nem na exportação (prova verde). Textos longos ficam como `changed`. Ressalva: SEC1-06.
- O seed não audita (`withoutModelEvents`) e só roda em `local`/`testing` (M0).

**Itens do M0 que vencem no M1**
- SEC-03 (fail-closed sem usuário) está corrigido e confirmado: até `Supplier::query()->update()` sem `actingAs` não altera nada nos testes. O teste de arquitetura "rota sem `auth` com model de empresa exige `signed`" está presente.

## Dependências

| Item | Resultado |
|---|---|
| `composer.lock` / `package-lock.json` | Sem alteração no M1 |
| `composer audit --locked` | **Nenhum advisory** |
| `npm audit` | **0 vulnerabilidades** |
