# ADR-0010: Resultado do edital por item

- **Status:** Aceita
- **Data:** 2026-11-27 (aceita por Jef)

## Contexto

Em pregões é comum a empresa vencer alguns itens e perder outros. Registrar um único resultado por edital não representa a vitória parcial e quebraria o pós-venda (empenho, compra e nota fiscal são dos itens vencidos).

## Decisão

O resultado é registrado **por item do edital**.

- Cada `tender_item` tem: `result` (`pending`, `won`, `lost`, `disqualified`, `ineligible`, `challenged`), `position`, `awarded_unit_price` e `awarded_total` (preenchidos quando `won`), `result_informed_at` e `result_informed_by`.
- Na data/hora da sessão, o job do ADR-0004 marca o edital como pendente; o usuário informa o resultado de cada item. A tela oferece o atalho "Aplicar a todos os itens".
- O status do edital é **derivado** dos itens: `pending` (algum item sem resultado), `won` (todos vencidos), `partially_won` (ao menos um vencido), `lost` (nenhum vencido). Exibição: "Venceu 3 de 5 itens".
- O pós-venda é liberado quando **ao menos um item** foi vencido.
- A nota de empenho referencia os itens vencidos (`commitment_note_items`: item, quantidade, valor unitário). Compra e margem são por item de empenho; a nota fiscal e a margem tributada são por empenho, com a margem consolidada por edital.

## Alternativas consideradas

- Resultado por edital inteiro: mais simples, mas não representa vitória parcial. Rejeitada.

## Consequências

- Muda `tender_items`, cria `commitment_note_items` e liga `purchases` ao item de empenho (SPEC seção 4).
- Telas afetadas: Informar resultado (08), lista de editais (03), dashboard (02), detalhe do edital (05) e pós-venda (09, 10).
- Testes: status derivado do edital para cada combinação; pós-venda bloqueado sem item vencido; empenho só aceita itens vencidos do mesmo edital e da mesma empresa.
