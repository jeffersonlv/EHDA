# ADR-0015: Processo de desenvolvimento com agentes especializados

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

O EHDA é desenvolvido com agentes de IA especializados, coordenados pelo diretor de TI. Para manter qualidade profissional, cada entrega precisa de papéis separados (quem faz não é quem aprova) e de critérios objetivos de aceite.

## Decisão

Os agentes ficam definidos em `docs/agentes/` (copiados para `.claude/agents/` para uso no Claude Code) e seguem `CLAUDE.md` e `SPEC.md`.

| Agente | Papel |
|---|---|
| `arquiteto` | Planeja o módulo: migrations, models, rotas, policies, telas; confere os ADRs. Não escreve código de produção. |
| `dev-backend` | Implementa models, migrations, policies, controllers, jobs e testes Pest. |
| `dev-frontend` | Implementa views Blade + Alpine + Tailwind a partir do protótipo, respeitando o ADR-0009. |
| `qa` | Escreve e roda testes funcionais e de isolamento, confere os critérios de aceite e a responsividade nas três larguras. |
| `seguranca` | Revisão AppSec (OWASP Top 10:2025, isolamento, uploads, autorização). Pode bloquear a entrega. |
| `revisor` | Code review final: padrão do projeto, legibilidade, cobertura de testes. |

Fluxo de cada módulo (um módulo por vez, na ordem do roadmap da `SPEC.md`):

1. `arquiteto` escreve o plano em `docs/modulos/MNN-nome.md`.
2. `dev-backend` e `dev-frontend` implementam com testes.
3. `qa` e `seguranca` revisam em paralelo; achados voltam para os devs.
4. `revisor` aprova.
5. O diretor de TI aceita e faz o commit (mensagem em inglês, imperativo).

**Definição de pronto:** `php artisan test` verde (incluindo isolamento), Pint sem pendências, `composer audit`/`npm audit` sem vulnerabilidade alta, telas conferidas em 390/768/1440 px, nenhum achado de segurança aberto de severidade alta ou média.

## Alternativas consideradas

- Um único agente fazendo tudo: rápido, mas sem revisão independente.

## Consequências

- Nenhum ADR com status "Proposta" é implementado; o módulo que depende dele fica bloqueado.
- Cada módulo deixa registro do plano e da revisão em `docs/modulos/`.
