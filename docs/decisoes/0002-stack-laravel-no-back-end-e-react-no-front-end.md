# ADR-0002: Stack: Laravel no back-end e React no front-end

- **Status:** Proposta
- **Data:** 2026-11-27

## Contexto

A stack principal da equipe é PHP/Laravel e React. O sistema é um SaaS administrativo com muitas regras de negócio, formulários e listas.

## Decisão

Back-end em Laravel (API REST, filas e agendador para jobs) e front-end em React (TypeScript). Banco relacional (MySQL ou PostgreSQL, a definir).

## Alternativas consideradas

- Laravel + Inertia/Livewire: menos separação, mas acopla front e back.
- Node.js no back-end: possível, mas fora da especialidade principal.

## Consequências

- Jobs agendados (ADR-0004) usam o scheduler e as filas do Laravel.
- Escolha do banco e da hospedagem ainda pendentes.
