# ADR-0010: Resultado do edital: por edital inteiro ou por item

- **Status:** Proposta
- **Data:** 2026-11-27

## Contexto

As telas atuais registram um único resultado para o edital inteiro. Em pregões é comum a empresa vencer alguns itens e perder outros.

## Decisão

**A decidir.** Opções:

1. **Por edital** (atual nas telas): um status por edital. Mais simples, mas não representa vitória parcial.
2. **Por item:** cada `EDITAL_ITEM` tem status, posição e valor; o edital mostra um resumo (ex.: "venceu 3 de 5 itens"). Nota de empenho e compra passam a se ligar aos itens vencidos.

Recomendação técnica: **por item**, porque reflete a realidade do pregão e evita retrabalho no modelo de dados depois que houver dados reais.

## Alternativas consideradas

Ver as opções acima.

## Consequências

- A opção por item muda `EDITAL_ITEM`, `NOTA_EMPENHO`, `COMPRA` e as telas de resultado e pós-venda.
- **Bloqueia a spec de pós-venda** até ser decidida.
