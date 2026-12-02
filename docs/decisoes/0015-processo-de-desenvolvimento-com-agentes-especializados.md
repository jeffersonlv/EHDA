# ADR-0015: Processo de desenvolvimento com agentes especializados

- **Status:** Aceita (revisada em 2026-12-02)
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

## Revisão de 2026-12-02 — uso responsável de recursos

Na semana de 27/11 o processo consumiu todo o limite semanal de uso: agentes Opus em paralelo, 6 a 8 rodadas por módulo e retrabalho, sem estimativa nem aviso. Jef definiu que os agentes devem trabalhar como um funcionário que preza pelo bem da empresa. A partir de agora:

1. **Modelos:** Sonnet ou Haiku para desenvolvimento, QA e revisão. Opus só quando realmente importa, com justificativa registrada pelo diretor.
2. **Processo enxuto:** plano (arquiteto) → implementação (dev) → **uma revisão única** que junta QA, segurança e code review (relatório `MNN-revisao.md`) → **uma rodada de correção** → aceite. Ajustes pequenos o diretor faz direto, sem abrir agente.
3. **Um agente por vez**, sem paralelismo.
4. **Orçamento:** antes de cada etapa o diretor informa uma estimativa de custo; ao final, o que foi consumido. Sem aprovação do Jef, não se inicia módulo novo.
5. **Escopo nos prompts:** pedir só o necessário, sem verificações redundantes (ex.: screenshots só das telas alteradas) e sem reler o projeto inteiro.

A definição de pronto continua a mesma: testes verdes, isolamento A×B, Pint, audits, telas em 390/768/1440, nenhum achado alto ou médio aberto.
