# EHDA

Plataforma SaaS multi-empresa para empresas que vendem a órgãos públicos por licitação: cadastro de editais, acompanhamento do resultado, cotação com fornecedores, simulação de preço e pós-venda (nota de empenho → compra → nota fiscal → margem).

> Status: **início do desenvolvimento** (Módulo 0, fundação). Roadmap e módulos bloqueados por decisões em aberto: `SPEC.md`.

## Estrutura

| Pasta | O que tem |
|---|---|
| `docs/visao-geral.md` | Fluxo do sistema, regras de negócio decididas e decisões em aberto |
| `docs/decisoes/` | Decisões de desenvolvimento (ADRs): o que foi decidido, por quê e o que está em aberto |
| `docs/modelo-de-dados.md` | Modelo de dados (ERD em Mermaid) e notas de modelagem |
| `design/prototipo/` | Protótipo navegável em HTML (abre offline, 21 telas, celular/tablet/desktop) |
| `design/exports/` | PDF de responsividade para o cliente (23 pranchas) |
| `design/canvas/` | Fontes das telas (`.dc.html`) do canvas de Design |
| `design/tools/` | Scripts que regeneram o protótipo e o PDF a partir de `design/canvas/` |

## Links

- Fluxo original (FigJam): https://www.figma.com/board/s5TWGa5Fd2NpagMmRkYYbx/Welcome-to-FigJam (fluxo + modelo de dados à direita)
- Canvas das telas (claude.ai): https://claude.ai/artifact/Ppc5rLckVBxT1Hh4RrAZXA
- Protótipo navegável (claude.ai): https://claude.ai/artifact/BR7qJW85TCEnw1oPmCEsSb

## Stack prevista

Mesma stack do Photo Party: PHP 8.3 + Laravel 13, MySQL, Blade + Alpine.js + Tailwind, testes em Pest, hospedagem no Hostinger. Detalhes em `docs/decisoes/` (ADR-0002, 0003 e 0014). Instruções para os agentes: `CLAUDE.md` e `SPEC.md`.
