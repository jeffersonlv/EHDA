# ADR-0005: Fornecedor com vários contatos (1:N)

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

Um único telefone/e-mail por fornecedor limita a negociação; é comum falar com vendedores diferentes.

## Decisão

Tabela `CONTATO` ligada ao fornecedor (1 fornecedor : N contatos), cada um com nome, telefone e e-mail, com marcação de contato principal.

## Alternativas consideradas

- Campos fixos de contato no fornecedor: descartado, não atende ao pedido.

## Consequências

- A solicitação de orçamento pode escolher a qual contato enviar.
