# M00 — Fundação · Revisão de código

- **Agente:** `revisor` (ADR-0015), revisão independente (não escrevi o código revisado).
- **Data:** 2026-11-27 · **Objeto:** repositório em `114c545` (M0 depois das correções de QA e segurança). Diferença revisada em detalhe: `b45a6cc..114c545` (correções); o restante do M0 conferido contra o plano.
- **Referências:** `CLAUDE.md`, `SPEC.md`, ADR-0003, ADR-0012 (aceitos), ADR-0013 (proposta; nada dele foi implementado além do previsto), `docs/modulos/M00-fundacao.md`, `M00-qa.md`, `M00-seguranca.md`.

## Veredito

**Mudanças necessárias** (2 itens pequenos, abaixo). Todo o resto está aprovado: com M-01 e M-02 corrigidos e os testes verdes, o M0 pode ser consolidado sem nova rodada completa de revisão (basta o revisor conferir o diff das duas correções).

## Comandos executados

| Comando | Resultado |
|---|---|
| `php artisan test` | 290 testes, 3134 asserções, verde, nenhum `skip` |
| `vendor/bin/pint --test` | limpo |
| `npx vitest run` | 7 testes, verde |
| `npm run build` | ok (`public/build` fica fora do Git, X15) |
| `migrate:fresh --seed` → `migrate:rollback --step=99` → `migrate` (SQLite) | ok |
| `git ls-remote` dos SHAs fixados no workflow | `actions/checkout` v4.4.0, `actions/setup-node` v4.4.0 e `shivammathur/setup-php` 2.40.0 (tag anotada) conferem |
| Teste descartável (não commitado) do escopo `forCompany()` com usuário logado | confirma M-01 |
| `bash` com `set -euo pipefail` + `trap … ERR` e falha dentro de função | o trap não dispara (confirma M-02) |

## Mudanças obrigatórias

### M-01 — `forCompany()` virou um bypass do escopo também com usuário logado (regressão da correção da SEC-03)

- **Onde:** `app/Models/Concerns/BelongsToCompany.php:76-81` (`scopeForCompany` agora faz `withoutGlobalScope('company')`); teste em `tests/Feature/Tenancy/CompanyIsolationTest.php:115-118`.
- **Problema:** antes da correção, `forCompany()` somava um filtro ao escopo global (com usuário logado, nunca ampliava o acesso). Agora ele **substitui** o escopo. Conferido: logado como usuário da empresa A, `Probe::query()->forCompany($empresaB)->count()` devolve **1** (registro da B) e `Role::query()->forCompany($empresaB)->count()` devolve **3**. O comentário do teste diz o contrário ("forCompany() de outra empresa não amplia o acesso pelo escopo"), mas o teste só confere `Probe::query()->count()`, sem chamar `forCompany()`.
- **Por que bloqueia:** hoje nenhum código de `app/` usa `forCompany()`, mas o M1 vai usá-lo nas URLs assinadas e em jobs, e o nome não sugere bypass. Uma chamada como `Document::forCompany($algo)` dentro de uma rota autenticada vira IDOR entre empresas — contra o ADR-0003 ("nega por padrão") e o próprio objetivo da SEC-03.
- **Correção sugerida:** com usuário autenticado, `forCompany()` não remove o escopo (ou, se a empresa pedida for diferente da do usuário, `whereRaw('1 = 0')`); só sem usuário autenticado ele troca o escopo pelo filtro explícito. Acrescentar ao teste: logado como A, `Probe::query()->forCompany($this->companyB)->count()` → `0` e `forCompany($this->companyA)` → `1`; e corrigir o comentário.

### M-02 — `update.sh`: a mensagem de erro da SEC-11 não aparece quando o `composer install` falha

- **Onde:** `deploy/update.sh:11` (`set -euo pipefail`) e `:55` (`trap … ERR`); `composer_run` é função (`:26`).
- **Problema:** sem `set -E` (errtrace), o trap `ERR` não é herdado por funções. Se o `composer install` (chamado por `composer_run`) falhar, o script sai com erro e o site **fica** em manutenção (o comportamento seguro da SEC-11 está certo), mas a mensagem "o site continua em manutenção… volte para a tag anterior" não é impressa. O plano e o `M00-fundacao.md` dizem que ela aparece "em caso de erro (composer, migration, caches)".
- **Correção:** `set -Eeuo pipefail` na linha 11. Conferir com `bash -n` e, quando possível, a simulação já listada nas pendências (falha forçada no `hostinger-dev`).

## Verificação dos achados de QA e segurança

Todos os testes dos revisores originais só perderam o `->skip(...)`; nenhuma asserção foi removida ou afrouxada (`git diff b45a6cc..114c545 -- tests/Feature/QA tests/Feature/Security/M00SecurityReviewTest.php`). O dev ajustou o próprio `CompanyIsolationTest` para o novo comportamento fail-closed (ver M-01).

| Achado | Correção no código | Situação |
|---|---|---|
| QA-01 / SEC-01 | `PasswordResetController@update` devolve sempre `passwords.token`; motivo real no canal `security` sem e-mail | Corrigido |
| QA-02 | `LoginController::destinationFor()`: `url.intended` só se for do mesmo host e da área do usuário; só caminho + query. Conferido que `//outro-host` e host diferente caem na home | Corrigido |
| QA-03 | `User::isCompanyAdmin()` exige `role.company_id === company_id` | Corrigido |
| QA-04 | `roles.system_key` (única por empresa, fora do `$fillable`, imutável no `updating`); `DefaultRoles::ensureFor()/find()`, seed, factory e `roleOf()` usam a chave; nome padrão já usado recebe sufixo | Corrigido |
| QA-05 | Topo desktop quebra linha (`break-words`, sem `truncate`); CNPJ/data `whitespace-nowrap`; selo `justify-self-start` | Corrigido (visual conferido pelo dev em 390/768/1440; não repeti no navegador) |
| SEC-02 | `users.remember_issued_at`; `LoginRequest` troca o token e grava a data a cada login com "Manter conectado"; `EnforceRememberLifetime` no grupo `web` encerra sessão via cookie sem data ou com mais de `ehda.remember_days` | Corrigido (ver sugestão S-02) |
| SEC-03 | Escopo nega tudo sem usuário autenticado | Corrigido, **mas** introduziu M-01 |
| SEC-04 | `PermissionManager::assertActorCompany()` em todos os métodos de escrita; `CrossCompanyException` → 404; `UserPolicy`; `User::resolveRouteBinding()` restrito à empresa do ator; `UserIsolationTest` cobre os 9 métodos e a rota | Corrigido |
| SEC-05 | `contents: read` no topo, `write` só no `build`; `persist-credentials: false` no `test`; ações por SHA (conferidos); `if:` entre aspas | Corrigido |
| SEC-06 | `ehda:create-admin` com `Password::defaults()` + `min:12`; troca de senha de admin existente zera o remember e derruba sessões | Corrigido |
| SEC-08 | `errors/405`, `4xx`, `5xx` sobre `errors.minimal`, textos em `lang/pt_BR/app.php` | Corrigido |
| SEC-11 | Sem `trap … up`; `artisan up` só no fim do caminho de sucesso | Corrigido no essencial; mensagem incompleta (M-02) |
| SEC-12 | `.env.example` com `SEED_PASSWORD=` vazio e nota de `LOG_LEVEL=warning`; seeder só em `local`/`testing`; senha aleatória se vazio | Corrigido |
| SEC-14 | Aviso no canal `security` no `SessionTerminator`; `critical` no boot de produção | Corrigido |

## Aderência ao plano e aos ADRs

- **ADR-0003:** `company_id` nunca vem do request (fora do `$fillable`, removido em `initializeBelongsToCompany`, `shouldBeStrict` fora de produção); 404 entre empresas antes de 403 (`CompanyScopedPolicy`, `RolePolicy`, `UserPolicy`, `CrossCompanyException`); UUID v4 nas URLs; teste A × B para trait, policies, `{user}` e `PermissionManager`. Pendente só M-01.
- **ADR-0012:** perfis por empresa com Admin do sistema imutável e único; matriz módulo × 5 ações; Ver implícito; ajuste individual nos dois sentidos; Admin ignora ajustes; último Admin ativo protegido nos eventos do model; gestão só pelo Admin (`ManagedByCompanyAdmin` + Gate `manage-company`); auditoria antes/depois no `PermissionManager`; telas ficam no M6 como decidido.
- **ADR-0013 (Proposta):** nada implementado além de `settings.timezone` — correto.
- **Desvios X1–X17:** todos aceitáveis. Observações: X4 ("Negar Ver" fecha o módulo) é a leitura restritiva e segura, mas precisa entrar no plano do M6 para o Jef confirmar; X5 continua registrado como SEC-13 (M6); X17 (editar migrations base) só é aceitável porque nada foi implantado — a partir do primeiro deploy, migrations novas.

## Qualidade

- Padrão Laravel/Photo Party seguido (Form Requests, policies, middlewares, traits, comandos, `config/ehda.php`, Pest com `it()` em inglês). Nomes claros; comentários de negócio em pt_BR; textos de interface via `lang/`.
- Migrations reversíveis (rollback completo em SQLite ok). Sem segredos versionados (`.env` fora; `SEED_PASSWORD` vazio no exemplo; `APP_KEY` do `phpunit.xml` só de teste). Sem `TODO`/`dd`/código morto encontrado.
- Testes significativos: isolamento A × B, matriz de permissões, último Admin, enumeração, remember-me no servidor, CSRF, headers, auditoria sem dado sensível, seed idempotente.

## Sugestões não bloqueantes

| # | Sugestão | Onde |
|---|---|---|
| S-01 | Duplicação pequena: `isCompanyAdmin() && canSignIn()` aparece no Gate `manage-company` e em `ManagedByCompanyAdmin::permission()`. Extrair `User::canManageCompany()` e usar nos dois. | `app/Providers/AppServiceProvider.php:91`, `app/Policies/Concerns/ManagedByCompanyAdmin.php` |
| S-02 | Efeito colateral da SEC-02: cada login com "Manter conectado" troca o único `remember_token` do usuário, então lembrar o celular desconecta o "lembrar" do computador. É aceitável (mais seguro), mas registrar no plano do M6/ajuda; se incomodar, token por aparelho em tabela própria. | `app/Http/Requests/Auth/LoginRequest.php:56-60` |
| S-03 | `ehda:create-admin` audita `platform.admin_created` também quando só troca a senha de um admin existente. Usar `platform.admin_password_changed` (ou `meta.updated = true`) para a trilha ficar clara. | `app/Console/Commands/CreateAdmin.php:80` |
| S-04 | `ProductionHardening` registra `critical` a cada requisição em produção se o driver de sessão não for `database` (mesmo padrão do aviso de `APP_DEBUG`). Pode inundar o log; avaliar aviso único (cache) no M8, junto com a SEC-10. | `app/Support/ProductionHardening.php:36-39` |
| S-05 | Vários `Role::withoutGlobalScope('company')->where('company_id', …)` em `DefaultRoles` e `User`. Depois de M-01, `forCompany()` (sem usuário) ou um helper `Role::ofCompany()` deixaria a intenção explícita e num lugar só. | `app/Services/Permissions/DefaultRoles.php:51,83,111`, `app/Models/User.php:220,243,257` |
| S-06 | Ordem das chaves em `lang/pt_BR/app.php` (`405`, `4xx`, `5xx` entre `419` e `429`). Só estética. | `lang/pt_BR/app.php:89-91` |
| S-07 | Para o M1: teste de arquitetura da SEC-03 ("rota fora de `auth` com binding de model `BelongsToCompany` exige `signed`") e o caminho único de URL assinada que confere a empresa codificada na assinatura. | plano do M1 |
| S-08 | O `revisor.md` pede o registro na seção "Revisão" do `MNN-nome.md`; este relatório ficou em arquivo próprio por pedido do diretor. Sugiro um link de uma linha em `M00-fundacao.md` na consolidação. | `docs/modulos/M00-fundacao.md` |

## Mensagens de commit propostas (repositório oficial)

Para consolidar o M0 em poucos commits lógicos (testes junto com o código que cobrem; `public/build` fica para o Actions). Os commits de governança e plano (`d0fe74b` a `cff4de5`) já existem e ficam como estão.

1. `Add Laravel 13 skeleton with Photo Party tooling and local fonts`
   Composer/npm, Pint, Pest, Vite, Tailwind with design tokens, Alpine CSP, Inter and Space Grotesk (OFL), base config and `.env.example`.
2. `Add company tenancy and permission engine with default roles`
   `companies`, `roles`, `users`, permission tables; `BelongsToCompany` (fail closed), `HasPublicUuid`, company-scoped policies (404 before 403), `PermissionResolver`/`PermissionManager`, default roles by `system_key`, last-admin protection, isolation tests (ADR-0003, ADR-0012).
3. `Add authentication, security hardening and audit log`
   Login with server-side 30-day remember-me, password reset without e-mail enumeration, throttling, security headers, production hardening, pt-BR error pages, `audit_logs` with IP anonymisation, `ehda:create-admin` and `ehda:create-company`, demo seeder for local/testing.
4. `Add responsive base layout and pt-BR translations`
   Guest, app and admin layouts, navigation (sidebar, top bar, bottom nav, drawer) filtered by permission, dashboard and read-only company list, translation and design-token tests.
5. `Add CI workflow and Hostinger deploy scripts`
   Read-only token by default, actions pinned by SHA, Pint/tests/Vitest/audits, asset build commit; tag-based `update.sh` that stays in maintenance on failure.
6. `Document M0 implementation, QA, security and code review`

Todos terminam com as linhas de atribuição exigidas pelo repositório.
