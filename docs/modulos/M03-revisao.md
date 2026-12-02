# M3 (Orçamentos) — revisão única (QA + segurança + code review)

- **Revisor:** agente `revisor` (ADR-0015, revisão de 02/12) · **Data:** 2026-12-02
- **Escopo:** commits 71099fa, b19152e, 2be7a70, 0f1012b, 31848ec (master).
- **Execução:** `php artisan test --compact` = 1034 passed (9622 asserções); `vendor/bin/pint --test` = passed.

## Veredito: **Aprovado**

Nenhum achado alto ou médio. Três achados baixos, não bloqueantes.

## Achados

### REV3-01 — Baixo — `app/Services/Quotes/QuoteNumberer.php:18`
`max(number) + 1`: ao excluir o orçamento de maior número, o próximo pedido reutiliza o mesmo ORC-NNNN. O plano (2.3) prevê exatamente `max + 1`, e não há colisão (empresa travada + `unique(company_id, number)`), mas um código citado por e-mail/telefone pode passar a apontar para outro pedido.
**Correção (opcional):** aceitar e documentar, ou guardar um contador por empresa. Decisão do diretor.

### REV3-02 — Baixo — `app/Http/Controllers/QuoteComparisonController.php:93` e `QuoteAnswerController.php:96`
O comparativo carrega todos os orçamentos do produto, e a prévia carrega todos os respondidos do produto para pegar o menor preço. Sem risco hoje; custo cresce com o histórico (ADR-0014, Hostinger).
**Correção:** na prévia, `orderBy('price')->first()` no banco; no comparativo, limitar o histórico ou agregar por fornecedor na consulta.

### REV3-03 — Baixo — `app/Support/Money.php:69` (`parse`)
Sem vírgula, o ponto é decimal: "1.234" em Quantidade vale 1,234 (a regra aceita 3 casas), não 1.234. Um usuário que digita o milhar à brasileira subestima o custo total em 1000x, sem erro. É a mesma convenção do M2 (`TenderRequest::normalizeQuantity`), então não é regressão.
**Correção:** tratar de forma única em M2 e M3 (por exemplo, ponto seguido de exatamente 3 dígitos sem vírgula vira milhar, ou dica no campo). Decisão do diretor.

## O que está OK

- **Isolamento (10 rotas):** `{quote}` por UUID com escopo da empresa (outra empresa = 404, inclusive admin da plataforma); produto, fornecedor, contato e item de edital resolvidos no escopo; contato de outro fornecedor, item de outro produto e fornecedor inativo recusados e nada é criado. Todas as rotas têm `auth`, `company` e `can:` (teste de arquitetura).
- **Mass assignment:** `$fillable` só com campos da solicitação e da resposta; status, número, vínculos, `answered_by`, `response_days` e `datasheet_*` só pelos serviços (`forceFill`); `answerData()` usa `safe()->only`.
- **Anexo PDF:** validação `extensions` + `mimetypes` + `PdfFile`, limite com tamanho na mensagem, nome UUID em `companies/{uuid}/quotes/`, disco privado, download sempre `attachment` com `Cache-Control: private, no-store`, caminho conferido contra a pasta da empresa, apagamento do antigo só depois do commit e do novo se a transação falha. Cota única (documentos + PDFs) com empresa travada; a troca que cabe por liberar o antigo funciona (`$freedBytes`). Limitadores nomeados `exports`, `downloads` e `document-uploads` nas rotas certas.
- **"Negar Ver":** `QuoteVisibility` usado em telas, filtros e CSV (lista e comparativo); sem Fornecedores não há contato, telefone, e-mail, link nem `mailto:`; sem Editais, `tender`/`tender_item` são removidos de toda a entrada (`ForgetsInput`, query + corpo + JSON); sem Produtos, termo de referência ausente; criar exige Ver em Produtos e Fornecedores.
- **CSV e saídas:** `CsvExporter::cell` neutraliza `= + - @ TAB CR`; Blade escapa tudo (sem `{!! !!}`); `mailto:` com e-mail e assunto/corpo em `rawurlencode`, sem quebra de linha injetável.
- **Funcional:** um orçamento por fornecedor na mesma transação, status aguardando para respondido com `response_days` e `answered_by` só na primeira resposta, devolutiva com linha travada. Comparativo em centavos inteiros sem float, empate com selo para todos, frete nulo fora do menor custo, selos só com 2 ou mais respondidos, aguardando sempre listados. Bloqueios da tabela 2.7 (fornecedor, contato sem alterar nada, produto, item de edital, edital) com FKs `restrict` de rede e testes.
- **Qualidade:** padrão M1/M2 (serviços, requests, policy, `GuardsDeletion`, `Auditable`); migration com `down()` e índices do plano; seeder idempotente; testes de isolamento, permissões, upload, CSV, comparativo e exclusão significativos.
- **Mudanças em testes do M1/M2:** apenas assinatura de `store(..., $folder)` nos dublês, inclusão de orçamentos na varredura de isolamento (com limite de exports elevado só no teste), contagem de arquivos do seeder e inversão do menu "Orçamentos" (agora existe). Nada foi enfraquecido.
