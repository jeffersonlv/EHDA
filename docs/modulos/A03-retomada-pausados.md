# A03 — Retomada dos itens pausados (NF, margem tributada, alertas por e-mail, CSV do pós-venda, anexos)

**Data:** 03/12/2026 · **Decisão de Jef:** retomar os quatro itens num lote só · **Estimativa:** US$8–10

Os desenhos já existem e continuam valendo: **NF e margem tributada** em `M05-pos-venda.md` (itens [b] pausados: tabelas `invoices`/`invoice_items`, regras R9, R11 real e R12, Δ estimado × real); **alertas por e-mail** em `M06-painel-configuracoes.md` (as mesmas fontes do painel, que já estão prontas); **CSV do pós-venda** em `M05-pos-venda.md` 3.7 (P14); **anexos** = P13 do M5 (PDF da nota de empenho; PDF/XML da NF), usando `DocumentStorage` e a cota de 500 MB por empresa que já existem.

## Execução (um lote, uma revisão)

Dois devs em sequência, para cada sessão caber no limite, e **uma revisão única** no fim, cobrindo tudo:

- **A03a — NF, margem tributada e CSV do pós-venda.** Fecha o fluxo empenho → compra → NF → margem real, com o Δ estimado × real, e exporta. O passo "Nota fiscal — em breve" do stepper vira o passo real. Fixture de margem tributada gerada pelo diretor, como nos lotes anteriores.
- **A03b — alertas por e-mail e anexos.** E-mail com fila (`QUEUE_CONNECTION=database`, cron de 1 min já ativo), preferências por usuário, cancelamento de envio, e nunca enviar valores de compra ou margem a quem não tem "Margens". Anexos: PDF do empenho e PDF/XML da NF, com as travas de upload do M2 (tipo, tamanho, cota, varredura do nome).

## Infraestrutura de e-mail (03/12/2026)

Caixa dedicada **ehda@uailabs.net** (plano de e-mail grátis do domínio `uailabs.net`, 100 caixas; a `no-reply@` é de outro sistema e não é tocada). Jef cria a caixa e a senha no hPanel e põe `MAIL_*` no `.env` do servidor (instruções em `_to_delete/ehda-mail.txt`): `smtp.hostinger.com`, porta 465, SMTPS. Em homologação os e-mails só saem de verdade depois dessa configuração; sem ela, o sistema segue com `MAIL_MAILER=log`.

## Implementação do A03a

**Escopo entregue:** nota fiscal por empenho, margem tributada (R9, R11 real, R12) e CSV do pós-venda. Alertas por e-mail e anexos ficam no A03b.

- **Tabelas** (`2026_12_08_000001/2`): `invoices` (1 por empenho, `unique`, `restrictOnDelete`; número, data, valor digitado) e `invoice_items` (1 por linha do empenho; `amount` gravado pelo servidor = R2 no registro; `tax_pct` nulo = a informar). Dinheiro `decimal(14,2)`, percentual `decimal(5,2)`; nada derivado é gravado. Reversíveis e verificadas (rollback + migrate, duas vezes).
- **Cálculo** (`MarginCalculator`, pura): `ItemMarginInput`/`ItemMargin` ganharam o tributo real, a margem tributada e o Δ do item; `ConsolidatedMargin` ganhou os conjuntos C (com tributo real) e B ∩ C (Δ), com "N de M itens". A base do tributo real é a venda S (igual ao valor do item na NF, porque o empenho fica travado). Fixture do diretor: grupo `taxed_margin` (10 casos) em `PostSaleFixtureTest`, mais o consolidado do PE 112 (R$ 11.454,50; Δ −R$ 364,50; −0,75 p.p.; 9,25% contra 8,50%).
- **Fluxo:** `InvoiceService`/`InvoiceController`/`InvoiceRequest`/`InvoicePolicy` (rotas `tenders.invoices.*` aninhadas no empenho). O valor da NF diferente do empenho é só aviso. Depois da NF o empenho fica travado (edição redireciona/erra, exclusão bloqueada com "Há nota fiscal registrada"). Auditoria: `invoices.{created,updated,deleted}` e `invoices.items_synced` (com os valores). O stepper tem 4 passos reais; a Margem só conclui com a NF completa (2.8).
- **Visibilidade:** número, data, valor e itens da NF com "Ver" em pós-venda; tributo real e todas as margens só com "Margens". Sem Margens o campo `items` é descartado da entrada e o tributo gravado é preservado (testado, inclusive por query string).
- **CSV** (`tenders.post-sale.export`, `throttle:exports`, `PostSaleReport` + `PostSaleCsv`, auditoria `post_sale.exported`): uma linha por item de empenho (e por item vencido ainda sem empenho, com o empenho em branco); colunas de compra, tributo e margem só com Margens (ver **e** exportar); fornecedor/orçamento/produto só com o "Ver" do módulo; `CsvNumber` nos números negativos e neutralização de fórmulas.
- **Desvios/observações:** o plano 3.7 coloca a exportação só em `financials.export`; aqui as colunas exigem também `financials.view` (sem efeito prático: Exportar sem Ver não existe no `PermissionResolver`, REV12-11). O passo 3 de quem não tem Margens fica "em andamento" enquanto houver tributo real em branco (estado só por existência, como no plano 2.8). Seed: o PE 112 ganhou a NF-e 004512 com 9,25% nos dois itens.
- **Verificação:** suíte Pest (1.624 testes), vitest (194), Pint, build, `migrate:fresh --seed` e capturas em 390 e 1440 px com e sem Margens (apagadas).

## Implementação do A03b

**Escopo entregue:** resumo diário por e-mail (o item pausado do M06) e anexos do pós-venda (P13).

### Alertas por e-mail

- **Fontes:** `DigestBuilder` não tem consulta própria: chama `DashboardData::for($user)` (mesmas fontes, limites e regras de "Ver" do painel) com o usuário colocado como autenticado só durante o cálculo, para o escopo da empresa valer. Tipos (`DigestType`): sessões em 7 dias, editais aguardando resultado, orçamentos sem resposta, documentações vencendo/vencidas, entregas atrasadas/previstas. O cartão de empenhos (único com R$) não entra; custo, frete, tributo e margem nunca são lidos pelo painel, logo nunca vão por e-mail. Sem linha para módulo sem "Ver"; sem nada a avisar, nenhum e-mail.
- **Envio:** `ehda:send-digests` roda a cada minuto (`routes/console.php`, antes do `queue:work`). Para cada empresa ativa cuja hora local está em [`EHDA_DIGEST_HOUR`, +3 h) reserva o dia do usuário com um `UPDATE` condicional em `users.digest_sent_on` (data local) e enfileira `SendDailyDigest` (só o id viaja; situação, preferências, permissões e conteúdo são relidos no envio). Duas execuções, ou o cron repetido, nunca geram dois resumos no mesmo dia. Se o SMTP falhar nas 3 tentativas, o dia fica perdido (vai para `failed_jobs`). Não recebem: usuário inativo, empresa suspensa, admin da plataforma, quem desligou. Com `MAIL_MAILER=log` nada é enfileirado nem reservado.
- **Preferências:** tela "Alertas por e-mail" em `/account/alerts` (menu da conta; admin da plataforma → 404): liga/desliga e tipos (só os que o perfil enxerga; os invisíveis mantêm o valor). Padrão: ligado, todos os tipos (`users.digest_enabled`, `digest_types` nulo). Auditoria `account.digest_updated`.
- **Cancelar:** link assinado `GET /digest/unsubscribe/{uuid}` (middleware `signed`, throttle 20/min por IP, sem login) que só desliga o resumo daquele usuário (`account.digest_unsubscribed`); também vai no cabeçalho `List-Unsubscribe`.
- **Teste de SMTP:** `php artisan ehda:mail-test {email}` envia uma mensagem de texto simples; recusa e-mail inválido e `MAIL_MAILER=log`, e mostra o erro do SMTP sem credenciais.

**Chaves do `.env` (servidor):**

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=ehda@uailabs.net
MAIL_PASSWORD=<senha da caixa>
MAIL_FROM_ADDRESS="ehda@uailabs.net"
MAIL_FROM_NAME="EHDA"
QUEUE_CONNECTION=database
APP_URL=<URL pública, usada nos links do e-mail>
EHDA_DIGEST_HOUR=8        # hora local da empresa (opcional; padrão 8)
```

**Validação na homologação:** (1) `php artisan config:clear` depois de editar o `.env`; (2) `php artisan ehda:mail-test seu@email` e conferir a chegada (e a pasta de spam); (3) confirmar o cron de 1 min do `schedule:run`; (4) logar, abrir "Alertas por e-mail" e salvar; (5) para forçar um envio, `EHDA_DIGEST_HOUR` = hora local atual e `php artisan ehda:send-digests` (o e-mail sai em até 1 min pela fila; só sai se houver alertas e se o dia ainda não foi reservado: `UPDATE users SET digest_sent_on = NULL WHERE email = '...'` refaz o teste); (6) clicar em "Deixar de receber" e ver o resumo desligado na tela; (7) repetir o comando e conferir que não chega um segundo e-mail.

### Anexos (P13)

- **Dados:** `attachment_path/original_name/size` em `commitment_notes` e `invoices` (migration `2026_12_09_000002`, reversível); fora do `$fillable` e da auditoria de model. Um arquivo por registro, substituível.
- **Regras:** PDF do empenho; PDF ou XML da NF. `AttachmentFile` valida pelo conteúdo (extensão, `finfo`, `%PDF-`; XML ≤ 2 MB, bem formado, sem `DOCTYPE`/`ENTITY`), PDF ≤ 10 MB; a extensão gravada vem do conteúdo. `DocumentStorage` ganhou as pastas `commitments`/`invoices`, extensão por pasta, `downloadFile` (PDF/XML, sempre `attachment`) e a soma dos anexos na cota única (`usedBytes`); nome UUID no disco privado. `AttachmentService` usa `createWithQuota` (cota com a empresa travada; troca só apaga o antigo depois do commit).
- **Rotas** (`tenders.commitment-notes.attachment.*` e `tenders.invoices.attachment.*`, GET/POST/DELETE): baixar = "Ver" em pós-venda; enviar/trocar/remover = "Editar". 404 entre empresas e entre editais; NF inexistente → 404. Auditoria `*.attachment_uploaded/replaced/removed/downloaded` sem caminho. A exclusão do empenho ou da NF apaga o arquivo depois do commit (exclusão bloqueada mantém o arquivo).
- **Tela:** bloco "Arquivo do empenho" e "Arquivo da nota fiscal" na página de pós-venda (390 e 1440 px conferidos). Seed: o PE 112 ganhou PDF no empenho e XML na NF.
- **Desvios:** o plano falava em "varredura do nome"; o nome enviado só é guardado saneado para exibição, nunca vira caminho. Testes de arquitetura/rotas e de suporte foram atualizados para as novas rotas (43 rotas `tenders.*`; `digest.unsubscribe` negada no acesso de suporte).

## Correções da revisão

Rodada única do ADR-0015 sobre `A03-revisao.md` (REV12-01 a REV12-11), cada achado com teste de regressão.

- **REV12-01 (média):** `SendDailyDigest` leva a data reservada e o fim da janela local (`retryUntil`). `failed()`, o `dispatch` que lança e o `MAIL_MAILER=log` no job devolvem a reserva (`DigestScheduler::release`, só se ainda for a daquela data) e registram `Log::warning` sem dados pessoais; a próxima execução reenfileira uma única vez, dentro da janela de 3 h.
- **REV12-02 (média):** `AttachmentFile` recusa BOM (UTF-8/16/32), NUL e `encoding` declarado diferente de UTF-8/ISO-8859-1; o DOCTYPE é decidido pelo parser (`DOMDocument`, `LIBXML_NONET`, sem `NOENT`/`DTDLOAD`) além da regex. Testes: UTF-16 LE/BE com DOCTYPE/ENTITY, `<!doctype` minúsculo depois de comentário; NF-e com namespace, CDATA e ISO-8859-1 aceita.
- **REV12-03 (média):** cancelamento em duas etapas. O GET assinado (validade de 30 dias, `temporarySignedRoute`) só mostra a confirmação; o POST na mesma URL assinada (`digest.unsubscribe.confirm`) desliga. O POST é isento de CSRF (`digest/unsubscribe/*`), porque o "one-click" dos clientes de e-mail não tem sessão nem token: a credencial é a assinatura. Cabeçalhos `List-Unsubscribe` e `List-Unsubscribe-Post: List-Unsubscribe=One-Click`.
- **REV12-04:** a parte de texto simples sai sem escape (`html_entity_decode` do mesmo template; `{!! !!}` segue proibido nas views) e os campos são reduzidos a uma linha.
- **REV12-05:** `DashboardData::for($user, $onlyKinds)` filtra o tipo antes dos limites (10 e 3 por tipo); o resumo passa só os tipos escolhidos.
- **REV12-06 (decisão do diretor):** o resumo diário nasce **ligado** para usuários ativos de empresas ativas quando o SMTP for ligado; a tela "Alertas por e-mail" e o link de cancelamento são a saída. Já é o comportamento, sem mudança de código. A mudança de fuso da empresa pode saltar um dia, como o teste de contrato documenta; DST não afeta.
- **REV12-07:** `ehda:mail-test` exige `--confirm` para destinatário fora do domínio de `MAIL_FROM_ADDRESS` (na validação da homologação, use `php artisan ehda:mail-test seu@email --confirm`).
- **REV12-08:** o caminho do PDF do empenho excluído é lido dentro da transação, com a linha travada.
- **REV12-09:** o grupo `consolidated_taxed_margin` (7 casos, `rule_consolidated_taxed`) do diretor é consumido em `PostSaleFixtureTest` contra `MarginCalculator::consolidate`; os 7 casos batem sem alterar a fixture.
- **REV12-10:** a exceção de `emails/` no `DesignTokensTest` ficou só para cor literal e `style=` inline; `<style>`, `<script>`, `on*=` seguem proibidos e há teste novo proibindo `<img`, `<link`, `<iframe`, `url(` e URLs literais nas views de e-mail.
- **REV12-11:** texto do desvio do CSV reescrito como "sem efeito prático".
