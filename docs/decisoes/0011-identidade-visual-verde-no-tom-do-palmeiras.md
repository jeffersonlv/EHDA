# ADR-0011: Identidade visual: verde no tom do Palmeiras

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

O cliente pediu que as cores do sistema sejam verdes, no tom do clube Palmeiras. Hoje o sistema usa azul (#1F4FD1 e variações) como cor principal.

## Decisão

Trocar a cor principal (botões, links, seleção, destaques) pelo verde no tom do Palmeiras. Só a cor: sem escudo, nome ou outros elementos da marca do clube. Os tons de alerta (laranja de "pendente") e de status continuam distintos do verde principal.

## Alternativas consideradas

- Manter o azul: contraria o pedido do cliente.

## Consequências

- Conferir contraste de texto (mínimo 4,5:1) e diferenciar o verde principal do verde de status "Venceu"/"Ativo".
- Implementação agendada para depois: canvas, protótipo, PDF e tokens do front-end.
