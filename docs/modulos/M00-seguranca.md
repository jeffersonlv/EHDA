# M00 — Revisão de segurança (Fundação)

- **Revisor:** agente `seguranca` (ADR-0015), revisão independente; não escrevi o código revisado.
- **Data:** 2026-11-27 · **Objeto:** repositório na revisão `e680f8c` (app Laravel na raiz), plano e desvios em `docs/modulos/M00-fundacao.md`.
- **Referências:** `CLAUDE.md`, `SPEC.md` seção 7, ADR-0003, ADR-0012, ADR-0014, `docs/SECURITY_REVIEW.md` do Photo Party (SR-01 a SR-24).
- **Provas de conceito:** `tests/Feature/Security/M00SecurityReviewTest.php`. Os testes descrevem o comportamento **seguro**; os que falham por causa de um achado estão marcados com `->skip('SEC-NN')` (removam o skip junto com a correção). Rodei todos sem o skip para confirmar a falha.

## Conclusão

**Aprovado com ressalvas.**

Nenhum achado alto ou médio. Os quatro achados baixos com prova de conceito (SEC-01 a SEC-04) não são exploráveis de forma relevante no M0 (não há rota de gestão de usuários nem rota sem `auth` que resolva model de empresa), mas **SEC-03 e SEC-04 precisam estar fechados antes do M1/M6**, que criam essas rotas. Sugiro registrá-los como pré-condição no plano do M1 (SEC-03) e do M6 (SEC-04).

| Severidade | Quantidade | IDs |
|---|---|---|
| Alta | 0 | — |
| Média | 0 | — |
| Baixa | 6 | SEC-01, SEC-02, SEC-03, SEC-04, SEC-05, SEC-06 |
| Informativa | 8 | SEC-07 a SEC-14 |

## Método

1. Leitura de todo o código de `app/`, `routes/`, `bootstrap/`, `config/`, `database/`, `resources/views`, `resources/js`, `public/.htaccess`, `deploy/` e `.github/workflows/` contra o OWASP Top 10:2025 e o modelo de ameaças multi-empresa (empresa A × empresa B, usuário comum × Admin da empresa × admin da plataforma, visitante anônimo).
2. Suíte existente: `php artisan test` → 202 testes verdes antes da revisão; com as provas: +3 verdes, 4 pulados (`SEC-01..04`).
3. Servidor real em modo produção (`APP_ENV=production`, `APP_DEBUG=true` de propósito, `APP_URL=https://...`, `php -d expose_php=On -S`) e `curl` nos headers, cookies, páginas de erro e `Host` forjado.
4. `composer audit --locked` e `npm audit` no EHDA e `composer audit --locked` no lock do Photo Party.
5. Busca por `{!! !!}`, consultas cruas, `eval`/`new Function` no build, segredos no histórico do Git.

## Achados

### SEC-01 — Enumeração de e-mail no POST de redefinição de senha · Baixa · A07

- **Onde:** `app/Http/Controllers/Auth/PasswordResetController.php:65-67` (devolve `__($status)` cru); `lang/pt_BR/passwords.php:7-8`.
- **Cenário:** o atacante envia `POST /reset-password` com qualquer token e um e-mail. E-mail inexistente → `passwords.user` ("Se o e-mail estiver cadastrado, enviaremos um link…"); e-mail existente → `passwords.token` ("Este link de redefinição de senha é inválido ou expirou."). A diferença confirma quem é cliente do EHDA (lista de e-mails de empresas que vendem ao governo), apesar do cuidado com login e "esqueci a senha". Limitado a 5 tentativas/min por IP (`throttle:password-reset`), mas sem limite por e-mail nem global.
- **Prova:** `SEC-01: answers the same error on reset for unknown e-mail and known e-mail with a bad token`.
- **Correção:** no `update()`, mapear qualquer status diferente de `PASSWORD_RESET` (inclusive `INVALID_USER`) para a mesma mensagem `passwords.token`. Opcional: logar o motivo real no canal `security`.
- **Photo Party:** mesmo problema (`PP: app/Http/Controllers/Auth/PasswordResetController.php:79` e `lang/pt_BR/passwords.php:7-8`).

### SEC-02 — "Manter conectado" de 30 dias só vale no navegador · Baixa · A07

- **Onde:** `config/auth.php:44-45` (define só a validade do cookie); `app/Http/Requests/Auth/LoginRequest.php:58`.
- **Cenário:** o cookie `remember_web_*` sai com `Max-Age=2592000` (30 dias, conferido com `curl`), mas o servidor não guarda a data de emissão: o par `id|remember_token|hash` continua aceito indefinidamente, até o usuário sair, trocar a senha ou ser desativado. Quem copia o cookie (máquina compartilhada, backup do perfil do navegador, XSS futuro — o cookie é `HttpOnly`, então XSS só o usa no próprio navegador) mantém acesso depois dos 30 dias decididos em P5. Testado: 31 dias depois, só com o cookie, `GET /dashboard` → 200.
- **Prova:** `SEC-02: stops honouring the remember-me cookie after 30 days on the server side`.
- **Correção:** gravar `remember_issued_at` (ou usar um token por aparelho em tabela própria com `expires_at`) e recusar o recaller vencido num listener de `Illuminate\Auth\Events\Authenticated`/`Login` com `viaRemember()`, ou num middleware que faça `logout()` quando `Auth::viaRemember()` e o token tiver mais de 30 dias. Ciclar o `remember_token` nesse momento.
- **Photo Party:** mesmo comportamento e pior: o PP não define `remember` no guard, então o cookie dura o padrão do Laravel (anos).

### SEC-03 — Escopo `BelongsToCompany` libera tudo quando não há usuário autenticado (fail-open) · Baixa · A01

- **Onde:** `app/Models/Concerns/BelongsToCompany.php:32-34` (`if (! $user instanceof User) return;`).
- **Cenário:** o ADR-0003 diz "escopo global por empresa do usuário autenticado; **nega por padrão**", mas, sem usuário, o escopo não filtra nada. Isso é intencional para fila e cron (D5), porém também vale para **requisição HTTP anônima**. No M1 virão downloads de PDF por URL assinada (ADR-0003 item 5), que normalmente não usam `auth`: se uma dessas rotas fizer binding `{document}` e esquecer de conferir a empresa (ou a assinatura não incluir a empresa), qualquer UUID de qualquer empresa resolve. Hoje não existe rota assim, por isso baixa.
- **Prova:** `SEC-03: does not resolve company records for a request without an authenticated user` (rota `web` sem `auth` com `{probe}` da empresa B → 200).
- **Correção:** fail-closed fora do console: sem usuário e `! app()->runningInConsole()` → `whereRaw('1 = 0')`. Rotas públicas legítimas (URL assinada) usam `withoutGlobalScope('company')` explicitamente **e** conferem a empresa codificada na assinatura. Para jobs, considerar exigir `forCompany()` (ex.: um "contexto de empresa" que o job declara) em vez de liberar tudo. Incluir um teste de arquitetura: toda rota fora do grupo `auth` que faça binding de model com `BelongsToCompany` precisa de `signed`.
- **Photo Party:** mesmo comportamento (`PP: app/Models/Concerns/BelongsToAccount.php:31-34`); lá há rotas de convidado sem login, mitigadas por token/URL assinada.

### SEC-04 — `PermissionManager` e `User` sem checagem de empresa: armadilha de IDOR para o M6 · Baixa · A01

- **Onde:** `app/Services/Permissions/PermissionManager.php:133-212` (`setOverride`, `setActive`, `deleteUser` não conferem se o alvo é da empresa de quem age); `app/Models/User.php:28-31` (sem escopo global, mas com `HasPublicUuid` → binding por UUID resolve usuários de **qualquer** empresa); `app/Providers/AppServiceProvider.php:91` (Gate `manage-company` não recebe o alvo); não existe `UserPolicy`.
- **Cenário:** no M6, uma rota natural como `PUT /settings/users/{user}/permissions` com `can:manage-company` resolve `{user}` da empresa B (User não tem escopo) e o Admin da empresa A consegue dar "Excluir Editais" a um usuário da B, desativá-lo ou excluí-lo — e a auditoria cai na empresa B com o autor da A. O ADR-0012 exige 404 entre empresas antes do 403. `assignRole` está protegido pelo invariante do model (perfil de outra empresa → `LogicException`), os outros três métodos não. No M0 não há rota que chame esses métodos.
- **Prova:** `SEC-04: refuses to change overrides or status of a user of another company` (Admin da A executa `setOverride` e `setActive` num usuário da B sem erro).
- **Correção:** (1) criar `UserPolicy extends CompanyScopedPolicy` (`sameCompany` → 404, depois `isCompanyAdmin` → 403) e usá-la em toda rota com `{user}`; (2) `User::resolveRouteBinding()` filtrando por `company_id` do usuário autenticado; (3) defesa em profundidade no `PermissionManager`: receber o ator (ou ler `Auth::user()`) e lançar exceção se `ator->company_id !== alvo->company_id`; (4) teste de isolamento A × B para cada método. Tratar como pré-condição do M6.
- **Photo Party:** não se aplica (não tem motor de permissões).

### SEC-05 — CI com token de escrita em todos os jobs e ações sem hash fixo · Baixa · A08 (integridade de software)

- **Onde:** `.github/workflows/build.yml:10-11` (`permissions: contents: write` no nível do workflow), `:21,24,31,51,54` (`actions/checkout@v4`, `shivammathur/setup-php@v2`, `actions/setup-node@v4` por tag móvel).
- **Cenário:** o job `test` só precisa ler, mas recebe `GITHUB_TOKEN` com escrita (e o `checkout` persiste a credencial no `.git/config`). Ele roda `composer install` (scripts e plugins `pestphp/pest-plugin`, `php-http/discovery`) e o código de terceiros da suíte. Uma dependência comprometida ou uma tag de ação reescrita (`setup-php@v2` é de terceiro) pode dar `git push` na `main`; o `build` commita `public/build` e o `update.sh main` (emergência) ou uma tag criada depois publicam isso no Hostinger. O `.npmrc` com `ignore-scripts=true` já reduz o risco do lado npm.
- **Correção:** `permissions: contents: read` no topo e `contents: write` só no job `build`; `persist-credentials: false` no `checkout` do `test`; fixar as ações por SHA completo (com o comentário da versão) e deixar o Dependabot de `github-actions` atualizá-las; proteger a `main` (push só pelo Actions/PR) e as tags `v*` (regra de proteção de tag).
- **Photo Party:** mesmo workflow (`PP: .github/workflows/build.yml:10-11`).

### SEC-06 — Senha do admin da plataforma mais fraca que a dos usuários · Baixa · A07

- **Onde:** `app/Console/Commands/CreateAdmin.php:39` (só `mb_strlen >= 12`).
- **Cenário:** a conta mais poderosa (vê todas as empresas; no M6 fará CRUD delas) aceita `aaaaaaaaaaaa`, enquanto usuários de empresa exigem `Password::defaults()` (10+, maiúsculas, minúsculas, números, símbolos). Sem 2FA (P9, risco aceito), a senha é a única barreira.
- **Correção:** validar com `Password::min(12)->letters()->mixedCase()->numbers()->symbols()`; ao trocar a senha de um admin existente, ciclar `remember_token` e chamar `SessionTerminator::terminateAll()`.
- **Photo Party:** mesma regra no `CreateAdmin` do PP.

### SEC-07 — `email_hash` é SHA-256 sem chave · Informativa · A09 / LGPD

- **Onde:** `app/Http/Requests/Auth/LoginRequest.php:65`; `app/Providers/AppServiceProvider.php:49`.
- **Cenário:** e-mail é um espaço pequeno e adivinhável; quem lê `audit_logs` ou `security.log` reverte o hash por dicionário. Continua sendo dado pessoal (pseudonimização fraca).
- **Correção:** `hash_hmac('sha256', $email, config('app.key'))`. Photo Party: igual.

### SEC-08 — Status sem página própria caem na página padrão do Symfony · Informativa · A02

- **Onde:** `resources/views/errors/` (há 401/403/404/419/429/500/503).
- **Cenário:** `DELETE /login` → 405 com a página "An Error Occurred: Method Not Allowed" em inglês e `<style>` inline (bloqueado pela CSP). Sem stack trace nem versão, só inconsistência.
- **Correção:** acrescentar `errors/4xx.blade.php` e `errors/5xx.blade.php` usando `errors::minimal`.

### SEC-09 — `audit_logs` "append-only" só por convenção · Informativa · A09

- **Onde:** `app/Models/AuditLog.php:16-20`; migration `2026_11_27_000001_create_audit_logs_table.php`.
- **Cenário:** nada impede `AuditLog::update()/delete()` no código; quem tiver acesso ao banco altera a trilha sem deixar rastro.
- **Correção:** eventos `updating`/`deleting` no model que lancem exceção (com exceção explícita para a anonimização de IP, hoje feita por query builder em `AnonymizeAuditIps`); opcionalmente encadear hash (`prev_hash`) ou exportar resumo diário para o log de segurança. Revisar no M8.

### SEC-10 — Nenhum alerta ativo de eventos de segurança · Informativa · A09

- **Onde:** `routes/console.php`.
- **Cenário:** lockouts, sessões encerradas por inatividade/suspensão e `Log::critical` de `APP_DEBUG` ficam só em arquivo/banco; ninguém é avisado. Mesmo ponto pendente do Photo Party (SR-13).
- **Correção:** comando agendado que resume o canal `security` e envia pelo SMTP do Hostinger (até o M8).

### SEC-11 — `update.sh` religa o site mesmo se a migration falhar; tags não verificadas · Informativa · A08

- **Onde:** `deploy/update.sh:52` (`trap '"$PHP" artisan up' EXIT`), `:44-46`.
- **Cenário:** se `composer install` ou `migrate --force` falhar, o `trap` tira o site da manutenção com código novo e banco antigo. A tag é baixada sem `git verify-tag`. O deploy por tag (SR-16 do PP) está corretamente aplicado; o `git fetch` sem `+` recusa uma tag já existente que tenha sido movida no GitHub.
- **Correção:** só `artisan up` no caminho de sucesso (deixar em manutenção e avisar em caso de erro); opcional: tags assinadas e `git verify-tag "$REF"`.

### SEC-12 — `.env.example` com padrões de desenvolvimento · Informativa · A02

- **Onde:** `.env.example:5` (`APP_DEBUG=true`), `:17` (`SEED_PASSWORD="Password!123"`), `:28` (`LOG_LEVEL=debug`), `:43` (`SESSION_SECURE_COOKIE=false`).
- **Cenário:** mitigado em produção pelo `ProductionHardening` (debug desligado e cookie `Secure` forçado — conferido com `curl`) e pelo seeder que recusa `APP_ENV=production`. Resta o risco de um ambiente de homologação público (`APP_ENV=staging`) semeado com senha conhecida e `admin@ehda.test` como admin da plataforma.
- **Correção:** deixar `SEED_PASSWORD=` vazio no exemplo; seeder recusar qualquer ambiente que não seja `local`/`testing`; comentar `LOG_LEVEL=warning` para produção.

### SEC-13 — Admin da plataforma pode gravar registro de qualquer empresa (desvio X5) · Informativa · A01

- **Onde:** `app/Models/Concerns/BelongsToCompany.php:52-57`.
- **Cenário:** autenticado sem empresa, o `creating` aceita qualquer `company_id` informado. Hoje só `DefaultRoles`/`PermissionManager::createRole` usam isso, com `company_id` vindo de um `Company` já carregado. Se uma tela futura copiar `company_id` do request para o model (`$model->company_id = $request->company_id`), o admin da plataforma grava em qualquer empresa sem trilha específica.
- **Correção:** restringir a um caminho explícito (ex.: `Company::runAsPlatform(fn () => ...)` que registra auditoria) em vez de liberar todo `creating` do admin da plataforma.

### SEC-14 — `SessionTerminator` silencioso fora do driver `database` · Informativa · A07

- **Onde:** `app/Services/SessionTerminator.php:15-17`.
- **Cenário:** com `SESSION_DRIVER=file` (fácil de trocar no hPanel), a redefinição de senha deixa de derrubar sessões abertas, sem aviso. O `remember_token` continua sendo ciclado.
- **Correção:** `Log::channel('security')->warning(...)` quando o driver não for `database`, ou exigir `database` no `ProductionHardening`.

## Verificado e OK

**Controle de acesso e multi-empresa (A01)**
- `BelongsToCompany`: escopo `company` com qualificação da coluna; admin da plataforma autenticado → `1 = 0` (D4); `creating` preenche/recusa `company_id`; `initializeBelongsToCompany` remove `company_id` do `$fillable` (o `Probe` declara de propósito e o teste confirma).
- `company_id`, `role_id`, `is_platform_admin`, `active` (User), `status`/`settings` (Company), `is_system_admin`/`company_id` (Role) fora do `$fillable`; `Model::shouldBeStrict()` fora de produção faz o mass assignment estourar. Nenhum `$request->all()` em model.
- Binding por UUID v4 (`Str::uuid()`, não v7) via `HasPublicUuid`; ID sequencial nunca em URL; `scopeBindings()` previsto para rotas aninhadas.
- 404 antes de 403: binding com escopo → 404; `CompanyScopedPolicy::sameCompany` → `denyAsNotFound` antes da permissão; `RolePolicy` idem; admin da plataforma → 404 em `/dashboard` e em toda policy de empresa; usuário de empresa → 404 em `/admin`.
- Todas as rotas do M0 têm `auth` + `company`/`platform-admin`; não há `Gate::before` de superusuário; teste de arquitetura obriga policies de empresa a estender `CompanyScopedPolicy`.
- Motor de permissões (ADR-0012): ajuste individual sobrescreve o perfil nos dois sentidos; "Ver" implícito; "Negar Ver" fecha o módulo (X4, interpretação restritiva — segura); Admin do sistema ignora ajustes; ação inexistente (Criar em Margens) negada no resolver e recusada no `setOverride`; empresa suspensa, inativo, sem perfil, perfil de outra empresa → nada; cache por requisição (`scoped`) e `forget()` após cada escrita.
- Escalonamento: nenhuma rota do M0 altera perfil, permissão, ajuste, `active` ou `role_id`; não-admin não passa no Gate `manage-company` (prova verde); `is_system_admin` não é atribuível por request nem alterável depois de criado; segundo Admin do sistema na mesma empresa recusado; `assignRole` com perfil de outra empresa recusado no model.
- Último Admin ativo: desativar, rebaixar, mover de empresa e excluir bloqueados no model (fora do `PermissionManager` também); `lockForUpdate` na empresa serializa as mudanças em MySQL. Observação: `update()` por query builder pula os eventos do model — não há esse uso no M0.

**Autenticação e sessão (A07)**
- Throttle: 5 tentativas por e-mail+IP/60 s (`LoginRequest`) + 20/min por IP (rota) + 5/min por IP no reset; `Lockout` → canal `security` sem senha.
- Timebox 600 ms em login e "esqueci a senha" (`auth.timebox_duration` é lido pelo `AuthManager` e pelo `PasswordBrokerManager` do Laravel 13.42); e-mail de reset na fila.
- Mesma mensagem (`auth.failed`) para e-mail inexistente, senha errada, inativo e empresa suspensa; "esqueci a senha" sempre responde `passwords.sent` (exceção: SEC-01 no POST do reset).
- Reset: token do broker (hash no banco), expira em 60 min, 1 pedido por minuto por e-mail, apagado após uso; nova senha com `Password::defaults()`; `remember_token` ciclado e sessões do banco apagadas (prova verde: cookie remember antigo deixa de valer após o reset).
- `session()->regenerate()` no login; logout só por POST com CSRF, `invalidate()` + `regenerateToken()`; `EnsureUserIsActive` encerra sessão (inclusive aberta por cookie remember — prova verde) de inativo ou empresa suspensa e audita.
- Cookies em produção (`curl`): `ehda-session` `secure; httponly; samesite=lax`; `remember_web_*` `Max-Age=2592000; secure; httponly; samesite=lax`; `XSRF-TOKEN` `secure; samesite=lax`. `Secure` forçado mesmo com `SESSION_SECURE_COOKIE` vazio.
- `redirect()->intended()` e redirecionamentos usam `APP_URL` em produção: `Host: evil.example` → `Location: https://<APP_URL>/login`.

**Injeção e XSS (A05)**
- Nenhum `{!! !!}` nas views; nenhum `DB::raw`/`selectRaw`/`whereRaw` com dado externo (o único `whereRaw` é a constante `1 = 0`); controllers proibidos de usar a facade `DB` (teste de arquitetura).
- CSP enviada de fato (`curl` em `/login` e no 404): `default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'` — sem `unsafe-*`; o servidor do Vite só entra em `local` com `public/hot` validado por regex.
- HTML do login sem `<script>` inline nem `style=`; build sem `eval`/`new Function`; `@alpinejs/csp` 3.17.5 com componentes registrados em `resources/js/components.js`.

**Configuração (A02)**
- Headers em toda resposta, inclusive erro: HSTS `max-age=31536000; includeSubDomains`, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()`, COOP `same-origin`.
- `X-Powered-By` ausente mesmo com `expose_php=On` (`header_remove`) e no `.htaccess`; `.htaccess` com `-Indexes`, bloqueio de arquivos ocultos e headers nos estáticos (SR-10/SR-11 do PP).
- `APP_DEBUG=true` com `APP_ENV=production` é desligado no boot (testado com o servidor: 404/419 genéricos, sem stack trace); páginas de erro em pt_BR sem CSS inline (exceção: SEC-08).
- `robots.txt` `Disallow: /` e `noindex` nas páginas; nada de recurso externo (fontes locais).
- `.env`, `vendor/`, `node_modules/`, `*.sqlite` fora do Git; nenhum segredo no histórico (`git log -p`); a `APP_KEY` do `phpunit.xml` é só de teste.
- `install.sh`: `.env` com `chmod 600`, sem seeders, `public_html` → `ehda/public` (código fora da web); `update.sh` por tag (SR-16 do PP fechada).
- `.npmrc` com `ignore-scripts=true`.

**Logs e auditoria (A09)**
- `audit_logs` com `auth.login`, `auth.login_failed` (sem e-mail em claro), `auth.logout`, `auth.password_reset`, `auth.inactive_session_ended`, `platform.*`, `permissions.*` (antes/depois), `users.*`; `AuditLogger` remove chaves `password|token|secret|key|hash` de `meta` recursivamente; `dontFlash` de senha/token.
- IP anonimizado após 90 dias (`ehda:anonymize-audit-ips`, diário); `security.log` com retenção de 90 dias.
- Pedido de link de reset não é auditado com e-mail.

**Dependências (A03)** — ver seção abaixo.

## Dependências

| Item | Versão / resultado |
|---|---|
| PHP / Composer | 8.3.6 / 2.8.12 |
| Node / npm | 22.23.5 / 10.9.9 |
| `laravel/framework` | 13.42.0 |
| `symfony/http-kernel`, `http-foundation` | 7.4.25 |
| `symfony/mailer`, `mime`, `routing`, `console`, `process`, `var-dumper` | 7.4.24 |
| `guzzlehttp/guzzle` / `league/commonmark` | 8.5.0 / 2.10.7 |
| `@alpinejs/csp` / `vite` / `tailwindcss` / `laravel-vite-plugin` / `vitest` | 3.17.5 / 8.3.8 / 3.4.19 / 3.2.1 / 5.1.0 |
| `composer audit --locked` (EHDA) | **Nenhum advisory** |
| `npm audit` (EHDA, todas as dependências) | **0 vulnerabilidades** |

**Desvio X12 (Symfony atualizado em relação ao lock do Photo Party): correto e confirmado.** `composer audit --locked` no lock do PP (`/home/claude/pp/composer.lock`, Symfony 7.4.22/23) acusa 5 advisories de 25/11/2026, todos corrigidos a partir de 7.4.24:

| CVE | Pacote | Impacto no Photo Party |
|---|---|---|
| CVE-2026-133743 | `symfony/http-kernel` | Fragmentos inline + headers encaminhados mudam URLs de `asset()`/`absolute_url()`. PP não usa fragmentos/ESI nem confia em proxies; `forceRootUrl` em produção. Baixo. |
| CVE-2026-133751 | `symfony/mailer` | `require_tls` contornável por MitM. PP usa porta 465 (TLS implícito, `MAIL_SCHEME=null`), não STARTTLS. Baixo. |
| CVE-2026-133755 | `symfony/mailer` | Resposta injetada logo após o STARTTLS. Mesmo raciocínio: baixo com 465. |
| CVE-2026-133746 | `symfony/routing` | `UrlGenerator` ainda gera URL para outro host (correção incompleta). Mitigado pelo `forceRootUrl` em produção. Baixo. |
| CVE-2026-133754 | `symfony/routing` | Valores de placeholder de host mandam a URL para outro host. PP não tem rotas com `->domain()`. Baixo. |

Recomendação para o PP: `composer update "symfony/*" --with-dependencies` (≥ 7.4.24) e novo deploy; o impacto prático é baixo, mas o CI do PP passaria a falhar se tivesse `composer audit` (o do EHDA tem).

## Resumo: o Photo Party tem o mesmo problema?

| Achado | Photo Party |
|---|---|
| SEC-01 | Sim (mesmo controller e mesmas mensagens). |
| SEC-02 | Sim, e pior (cookie remember com a validade padrão do Laravel). |
| SEC-03 | Sim (`BelongsToAccount` também não filtra sem usuário). |
| SEC-04 | Não se aplica. |
| SEC-05 | Sim (mesmo workflow). |
| SEC-06 | Sim (mesmo `CreateAdmin`). |
| SEC-07, SEC-10 | Sim (SEC-10 = SR-13 pendente). |
| SEC-08, SEC-09, SEC-11 a SEC-14 | Parcialmente/não avaliado no PP; específicos da implementação do EHDA ou já registrados lá. |
| Symfony (X12) | Sim: lock do PP com 5 advisories. |
