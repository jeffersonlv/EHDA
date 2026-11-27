# ADR-0009: Interface responsiva sem perda de informação

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

O cliente precisa usar o sistema em qualquer aparelho, e foi exigido que nenhuma informação se perca no celular e que o espaçamento seja consistente.

## Decisão

Três referências de tela: celular (até 599 px, referência 390), tablet (600 a 1023 px, referência 768) e desktop (a partir de 1024 px, referência 1440).
- Tabelas viram cards com todos os campos no celular.
- Menu lateral vira barra superior e navegação inferior, mantendo os contadores.
- Formulários em 1 coluna (celular) ou 2 (tablet), alvos de toque de 44 px.
- Margens de página de 32/24/16 px; nenhum texto a menos de 16 px de uma borda.

Referência visual: `design/prototipo/` e `design/exports/`.

## Alternativas consideradas

- Tabelas com rolagem horizontal no celular: descartado, esconde informação.

## Consequências

- Toda tela nova precisa ser validada nos três tamanhos (critério de aceite de QA).
