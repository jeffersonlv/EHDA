# ADR-0008: Orçamento com data de solicitação, em uma tabela única

- **Status:** Proposta
- **Data:** 2026-11-27

## Contexto

O fluxo tem duas etapas: a empresa solicita o orçamento e depois registra a devolutiva do fornecedor. A data de solicitação foi pedida explicitamente.

## Decisão

**Aceito:** o orçamento registra a data de solicitação (e a data da resposta).

**Proposto:** solicitação e devolutiva ficam na mesma tabela `ORCAMENTO`, com status "aguardando feedback" ou "respondido". Solicitar a vários fornecedores cria um orçamento por fornecedor.

## Alternativas consideradas

- Tabelas separadas para solicitação e devolutiva: permite várias devolutivas por pedido, mais complexo.

## Consequências

- Permite medir o tempo de resposta de cada fornecedor.
- O comparativo por produto lista os orçamentos respondidos lado a lado.
