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
- **Desvios/observações:** o plano 3.7 coloca a exportação só em `financials.export`; aqui as colunas exigem também `financials.view`. O passo 3 de quem não tem Margens fica "em andamento" enquanto houver tributo real em branco (estado só por existência, como no plano 2.8). Seed: o PE 112 ganhou a NF-e 004512 com 9,25% nos dois itens.
- **Verificação:** suíte Pest (1.624 testes), vitest (194), Pint, build, `migrate:fresh --seed` e capturas em 390 e 1440 px com e sem Margens (apagadas).
