# M2 (Editais) - Revisão única (QA + segurança + código)

Data: 02/12/2026 · Branch `m2-editais` (HEAD feae5a6) · Revisor: ehda-review (ADR-0015, revisão de 02/12)

## Veredito: Aprovado

Nenhum achado alto ou médio. Os três baixos podem ir para o backlog.

Execuções: `php artisan test --compact` = 903 passaram (8225 asserções); `vendor/bin/pint --test` = passed; `migrate:fresh --seed` seguido de `ehda:refresh-tender-status` duas vezes = "0 marcados" nas duas (idempotente); `migrate:rollback --step=4` + `migrate` = ok.

## Achados

### REV2-01 (baixa) Contagens de editais visíveis sem "Ver" em Editais
- `app/Http/Controllers/PublicBodyController.php:28` + `resources/views/public-bodies/index.blade.php:58`: a coluna "Editais" (`tenders_count`) aparece para quem não tem `tenders.view`; só a data do último edital foi protegida (`:31`, teste existente).
- `app/Http/Controllers/DocumentController.php:38` (`withCount('tenders')`) mostra "Usado em N editais" na lista de Documentações, também sem `tenders.view`.
- Só números agregados, sem identificar editais; coerente com o resto (bloqueios de exclusão já citam contagens). Correção sugerida: ocultar a coluna/contagem sem `tenders.view` (ou registrar a decisão no plano como aceita).

### REV2-02 (baixa) Job percorre empresa por empresa a cada minuto
- `app/Console/Commands/RefreshTenderStatus.php:36`: uma consulta por empresa por minuto. Correto e isolado, mas custa N consultas/minuto com muitas empresas. Correção sugerida (se a base crescer): uma consulta com `select distinct company_id` sobre `status = scheduled and session_at <= now` e iterar só essas empresas. Sem ação agora.

### REV2-03 (baixa) Teste sem cobertura do arredondamento de quantidade em item travado
- `app/Services/Tenders/TenderService.php:~170` (`lockedFieldsChanged` compara com tolerância 0,0005 em float). Não há teste da fronteira (ex.: 1.0004 vs 1.000 com 3 casas). Risco real nulo (coluna com 3 casas e regra `decimal:0,3`), apenas hardening: comparar como string normalizada ou `bccomp`.

## Verificado e OK

Segurança
- Rotas aninhadas: `scopeBindings()` com `{document}` = específicos do edital e `{generalDocument}` = gerais anexados; `Document::resolveRouteBinding` (só gerais) não interfere porque o binding filho usa a relação. IDOR entre editais e entre empresas coberto em `TendersIsolationTest`/`TendersCrossModuleTest` (404 em todas as rotas parametrizadas, inclusive para o admin da plataforma).
- IDs de outra empresa em `public_body`, `items.*.product` e `document_uuids`: `Rule::exists(...)->where(company_id)` + conferência de novo no serviço; anexar documento geral de outra empresa ou um específico falha com validação (`general()` + checagem de `company_id`).
- Mass assignment: `$fillable` de Tender = number/object/portal/clarification; TenderItem = number/unit/quantity; `status`, `status_pending`, `created_by`, `company_id`, `result*` só por `forceFill` no serviço/Updater; `items.*` restrito por `array:uuid,number,product,quantity,unit`; `items.*.uuid` só de itens do próprio edital e proibido na criação.
- Upload específico: PDF (extensão + mimetype + `PdfFile`), tamanho máximo, cota com trava dentro da transação (`createWithQuota`, reaproveitado do M1), arquivo apagado se a transação falhar, disco privado, download sempre attachment, limitadores `document-uploads`/`downloads`/`exports`.
- `ehda:refresh-tender-status`: `forCompany()` por empresa, relê e trava a linha antes de gravar, só seleciona `scheduled` com sessão vencida, sem vazamento entre empresas.
- Sessão no passado: confirmação exigida na criação e quando o instante muda na edição, validada no servidor (`after()` do Form Request); `confirm_past_session` não altera status.
- XSS: nenhum `{!! !!}` nem `x-html` nas views de editais. CSV: `CsvExporter` neutraliza `= + - @ TAB CR`; export sem colunas do órgão quando não há "Ver" em Órgãos.
- "Negar Ver": órgão e produto ocultos (lista, detalhe, formulário, busca, filtros, export), mantendo o valor salvo na edição; abas/documentos gerais só com "Ver" em Documentações; aba "Específicas" exige os dois "Ver" (403 no resto). Ressalva: REV2-01.

Funcional
- Status derivado dos itens (`TenderStatusResolver`, função pura, tabela coberta por teste unitário); gravado só pelo `TenderStatusUpdater` (grava e audita apenas se mudou).
- Job idempotente, em UTC com conversão de fuso só na entrada (`CompanyClock`; lacuna do horário de verão rejeitada, ambiguidade = primeira ocorrência); alerta de validade pela data local da sessão.
- Limite de 1 a 300 itens, número do item 1..9999 único, renumeração/troca sem esbarrar no unique (deslocamento +10000 cabe em `unsignedSmallInteger`), item com resultado não sai nem muda.
- Bloqueios: edital com resultado informado, órgão e produto com edital (FK restrict), documento geral anexado; exclusão do edital apaga específicos (linhas na transação, arquivos depois do commit) e mantém os gerais.

Qualidade
- Segue o padrão M0/M1 (policy herdando `CompanyScopedPolicy`, Form Requests, serviços, auditoria com meta.tender, teste de arquitetura e de rotas, seeder, i18n pt_BR). Migrations reversíveis (`down()` testado). Testes significativos (isolamento, permissões, fuso, status, comando, cota, exclusão, export, auditoria, JS).
