# ADR-0001: Registrar decisões de desenvolvimento como ADRs

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

O projeto vai ser desenvolvido com apoio de agentes especializados (back-end, front-end, testes, segurança). Eles e qualquer pessoa nova precisam saber o que foi decidido, por quê e o que ainda está em aberto, sem depender do histórico de conversas.

## Decisão

Cada decisão relevante de produto, arquitetura ou processo vira um arquivo em `docs/decisoes/`, numerado em sequência (`NNNN-titulo.md`), no formato do `TEMPLATE.md`. Decisões não são apagadas: quando mudam, um novo ADR substitui o anterior e o antigo recebe o status "Substituída por ADR-NNNN".

## Alternativas consideradas

- Manter só um documento único de requisitos: perde o histórico do porquê.
- Registrar em issues do GitHub: bom para tarefas, ruim para consulta das regras vigentes.

## Consequências

- A spec e os agentes de desenvolvimento usam os ADRs com status **Aceita** como fonte de verdade.
- ADRs com status **Proposta** não podem ser implementados sem aprovação.
