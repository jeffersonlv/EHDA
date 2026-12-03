# A03 — Retomada dos itens pausados (NF, margem tributada, alertas por e-mail, CSV do pós-venda, anexos)

**Data:** 03/12/2026 · **Decisão de Jef:** retomar os quatro itens num lote só · **Estimativa:** US$8–10

Os desenhos já existem e continuam valendo: **NF e margem tributada** em `M05-pos-venda.md` (itens [b] pausados: tabelas `invoices`/`invoice_items`, regras R9, R11 real e R12, Δ estimado × real); **alertas por e-mail** em `M06-painel-configuracoes.md` (as mesmas fontes do painel, que já estão prontas); **CSV do pós-venda** em `M05-pos-venda.md` 3.7 (P14); **anexos** = P13 do M5 (PDF da nota de empenho; PDF/XML da NF), usando `DocumentStorage` e a cota de 500 MB por empresa que já existem.

## Execução (um lote, uma revisão)

Dois devs em sequência, para cada sessão caber no limite, e **uma revisão única** no fim, cobrindo tudo:

- **A03a — NF, margem tributada e CSV do pós-venda.** Fecha o fluxo empenho → compra → NF → margem real, com o Δ estimado × real, e exporta. O passo "Nota fiscal — em breve" do stepper vira o passo real. Fixture de margem tributada gerada pelo diretor, como nos lotes anteriores.
- **A03b — alertas por e-mail e anexos.** E-mail com fila (`QUEUE_CONNECTION=database`, cron de 1 min já ativo), preferências por usuário, cancelamento de envio, e nunca enviar valores de compra ou margem a quem não tem "Margens". Anexos: PDF do empenho e PDF/XML da NF, com as travas de upload do M2 (tipo, tamanho, cota, varredura do nome).

## Infraestrutura de e-mail (03/12/2026)

Caixa dedicada **ehda@uailabs.net** (plano de e-mail grátis do domínio `uailabs.net`, 100 caixas; a `no-reply@` é de outro sistema e não é tocada). Jef cria a caixa e a senha no hPanel e põe `MAIL_*` no `.env` do servidor (instruções em `_to_delete/ehda-mail.txt`): `smtp.hostinger.com`, porta 465, SMTPS. Em homologação os e-mails só saem de verdade depois dessa configuração; sem ela, o sistema segue com `MAIL_MAILER=log`.
