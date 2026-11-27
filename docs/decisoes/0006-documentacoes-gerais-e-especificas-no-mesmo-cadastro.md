# ADR-0006: Documentações gerais e específicas no mesmo cadastro

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

Licitações exigem documentos da empresa que se repetem em vários editais (certidões, contrato social) e documentos próprios de cada edital. Os dois têm o mesmo sentido para o usuário.

## Decisão

Um único cadastro `DOCUMENTO` com `edital_id` opcional: vazio significa documento geral da empresa, reutilizável; preenchido significa específico do edital. No edital é possível anexar documentos gerais existentes. Documentos gerais têm validade e alerta de vencimento.

## Alternativas consideradas

- Duas tabelas separadas: duplica telas e regras.

## Consequências

- O edital mostra se algum documento geral vence antes da data da sessão.
