# Mapa da área do admin da plataforma (/admin)

Mapa das telas, rotas e permissões da área `/admin`, que só o **admin da plataforma** acessa. Qualquer outro usuário recebe **404** (a área não se revela). Fonte: `routes/admin.php`, `routes/support.php`, `config/ehda.php` (`admin_navigation`) e `resources/views/admin/`. Atualizado em 2026-12-28.

## Menu lateral (`config/ehda.php` → `admin_navigation`)

| Item | Rota | Tela |
|---|---|---|
| Empresas | `admin.dashboard` | Lista de empresas, com ações de editar e suspender/reativar |
| Suporte | `admin.support-tickets.index` | Chamados de todas as empresas: ler, responder, encerrar (ADR-0028) |
| Financeiro | `admin.finance.index` | Painel financeiro da plataforma (A06) |
| Planos e limites | `admin.plans.index` | Cota de armazenamento por plano |

Fora do menu: a **coleta do PNCP** (`admin.pncp.index`) e a **criação de empresa** (`admin.companies.create`) são alcançadas por botões no painel de Empresas.

## Telas e rotas

Todas as rotas abaixo usam o prefixo `/admin`, o middleware `auth` e `platform-admin`, e o nome começa por `admin.`.

### Empresas (`CompanyController`)

| Tela | Método e URL | Rota | Permissão |
|---|---|---|---|
| Painel de empresas | GET `/` | `dashboard` | `viewAny Company` |
| Nova empresa | GET `/companies/create` | `companies.create` | `create Company` |
| Criar empresa (com o primeiro Admin) | POST `/companies` | `companies.store` | `create Company` |
| Credenciais de acesso | GET `/companies/credentials` | `companies.credentials` | `viewAny Company` |
| Editar empresa | GET `/companies/{company}` | `companies.edit` | `update company` |
| Salvar empresa | PUT `/companies/{company}` | `companies.update` | `update company` |
| Recriar senha do Admin | POST `/companies/{company}/admins/{admin}/password` | `companies.admin-password` | `update company`, throttle |
| Suspender / reativar | PATCH `/companies/{company}/status` | `companies.status` | `suspend company` |
| Plano da empresa | GET `/companies/{company}/plan` | `companies.plan.edit` | `update company` |
| Trocar plano | POST `/companies/{company}/plan` | `companies.plan` | `update company` |
| Cancelar plano | POST `/companies/{company}/plan/cancel` | `companies.plan.cancel` | `update company` |
| Módulos adicionais (ativação) | POST `/companies/{company}/plan/modules/{module}` | `companies.plan.modules` | `update company` |

Módulos adicionais são ativados por empresa pela tela do plano (`company_module_activations`, catálogo em `config/addons.php`). Serve ao PNCP (A08) e aos módulos liberáveis: Orçamentos, Calculadora, Resultado e pós-venda e Documentações (ADR-0027).

### Manutenção da empresa pela plataforma (ADR-0016)

Mesmas ações que o Admin da empresa faz em Configurações. Ficam sob `/admin/companies/{company}/…`, com `acting-company`, `can:update,company` e `scopeBindings()`. Usuário ou perfil de outra empresa dá **404**. A auditoria registra `meta.via = "platform"`.

| Tela | URL (sob `/admin/companies/{company}`) | Rota |
|---|---|---|
| Perfis | `/roles`, `/roles/create`, `/roles/{role}` | `companies.roles.*` |
| Usuários | `/users`, `/users/create`, `/users/{user}` | `companies.users.*` |
| Credenciais dos usuários | `/users/credentials` | `companies.users.credentials` |
| Ativar / desativar usuário | PATCH `/users/{user}/active` | `companies.users.active` |
| Redefinir senha | POST `/users/{user}/reset-password` | `companies.users.reset-password`, throttle |
| Retirar o login em duas etapas (ADR-0029) | DELETE `/users/{user}/two-factor` | `companies.users.two-factor.reset`, throttle |
| Permissões individuais | `/users/{user}/permissions` | `companies.users.permissions.*` |

### Financeiro da plataforma (A06)

Telas de `FinanceController`, com abas `resumo`, `projecao`, `assinaturas` e `lancamentos`.

| Tela | URL | Rota |
|---|---|---|
| Painel (abas e exportação CSV) | GET `/financeiro` | `finance.index` |
| Saídas | GET `/financeiro/saidas` | `finance.expenses` |
| Registrar saída | POST `/financeiro/saidas` | `finance.expenses.store` |
| Estornar saída | POST `/financeiro/saidas/{expense}/estorno` | `finance.expenses.reverse` |
| Registrar pagamento | POST `/financeiro/pagamentos` | `finance.payments.store` |
| Imposto | POST `/financeiro/impostos` | `finance.tax.store` |
| Alertas | PUT `/financeiro/alertas` | `finance.alerts.update` |
| Preços | PUT `/financeiro/precos` | `finance.prices.update` |

### Planos e limites

| Tela | URL | Rota |
|---|---|---|
| Cota de armazenamento por plano | GET `/planos` | `plans.index` |
| Salvar cota de um plano (`silver`, `gold`, `diamond`, `ia`) | PUT `/planos/{plan}` | `plans.update` |

A cota sobrepõe `config/plans.php`.

### Coleta do PNCP (ADR-0023)

| Tela | URL | Rota |
|---|---|---|
| Status da coleta (somente leitura) | GET `/pncp` | `pncp.index` |

Botão no painel de Empresas. Não está no menu lateral.

## Acesso de suporte ("Acessar como", ADR-0016)

| Ação | URL | Rota | Observação |
|---|---|---|---|
| Iniciar | POST `/support/impersonation/{company}/{user}` | `support.impersonation.start` | `platform-admin`, `acting-company`, `can:update,company`, throttle 30/min |
| Encerrar | POST `/support/impersonation/end` | `support.impersonation.end` | Só quem está em acesso de suporte; senão 404 |

Validade de 60 minutos, imposta pelo middleware `EnforceImpersonation`.

## Regras que valem para toda a área

- Não existe rota de exclusão de empresa. Só suspender e reativar.
- Admin da plataforma nunca rebaixa plano; só sobe (ver `CONTEXTO-NOVA-SESSAO.md`, seção 6).
- Toda ação sensível tem throttle (recriar senha de Admin e de usuário).
- Isolamento: `{company}` e `{user}` resolvidos com `scopeBindings()` dentro da empresa da URL.

## Testes existentes

- `tests/Feature/Admin/CompaniesManagementTest.php`
- `tests/Feature/Admin/CompanyMaintenanceTest.php`
- `tests/Feature/PublicNotices/AdminStatusTest.php`
- `tests/Feature/Plans/PlanManagementTest.php`, `PlanLimitsTest.php`, `PlanCancellationTest.php`, `PlatformCancellationTest.php`
- `tests/Feature/Architecture/RouteArchitectureTest.php` (cada rota de empresa precisa de `auth`, `company` e `can:`)

## Pendências conhecidas

- A coleta do PNCP (`admin.pncp.index`) não está no menu lateral; só pelo botão do painel de Empresas.
