# Agentes especializados

Definições dos agentes do ADR-0015, no formato de subagentes do Claude Code.

Para ativá-los no Claude Code, copie para `.claude/agents/` na raiz do projeto (o Claude não pode escrever nessa pasta remotamente):

```powershell
# PowerShell, na pasta C:\Users\jeffe\CLAUDE\EHDA
New-Item -ItemType Directory -Force .claude\agents | Out-Null
Copy-Item docs\agentes\*.md .claude\agents\ -Exclude README.md
```

| Agente | Quando usar |
|---|---|
| `arquiteto` | Início de cada módulo: plano em `docs/modulos/` |
| `dev-backend` | Migrations, models, policies, controllers, jobs, testes |
| `dev-frontend` | Views Blade + Alpine + Tailwind a partir do protótipo |
| `qa` | Testes funcionais, isolamento e responsividade |
| `seguranca` | Revisão OWASP; pode bloquear a entrega |
| `revisor` | Code review final antes do aceite |
