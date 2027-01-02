# M00 — Fundação

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. Motor de permissões, `BelongsToCompany`, perfis (ADR-0012) e a configuração de planos estão no código. Os ADRs 0012 e 0013 hoje são Aceita, não Proposta. Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015) · **Data:** 2026-11-27 · **Situação:** plano pronto para `dev-backend` e `dev-frontend`
- **Linha do roadmap (SPEC 8):** Laravel 13, auth (login, recuperar senha), empresas e usuários, `BelongsToCompany` + testes de isolamento, headers de segurança, auditoria, layout base responsivo (menu lateral / barra + nav inferior), tokens de cor, CI, deploy.
- **Projeto de referência:** Photo Party (`jeffersonlv/photoparty`, clone em `/home/claude/pp`). Neste documento, "PP:" indica o caminho do arquivo de origem no Photo Party.
- **Este plano não contém código de produção.** Nomes de código em inglês; textos da interface em pt_BR via `lang/`.

---

## 1. Escopo e ADRs

### 1.1 Dentro do M0

1. Esqueleto Laravel 13 (PHP 8.3, `config.platform.php = 8.3`), Pest 4, Pint, Vite + Tailwind 3 + Alpine (`@alpinejs/csp`).
2. Autenticação: login (com "Manter conectado"), logout, esqueci a senha / redefinir senha, throttle, sessão regenerada, timebox anti-enumeração, e-mail de reset pela fila.
3. `companies` (tenant) e `users` (`company_id` nulo = administrador da plataforma), com campo `role`.
4. Trait `BelongsToCompany` (espelho de `BelongsToAccount`), trait `HasPublicUuid`, policy base com a regra **404 entre empresas**, testes de isolamento A × B.
5. Middlewares: headers de segurança, usuário ativo, usuário de empresa, administrador da plataforma.
6. `audit_logs` + `AuditLogger`, canal de log `security`.
7. Layout Blade base responsivo (protótipo `design/`): menu lateral no desktop; barra superior + navegação inferior + gaveta no celular/tablet; tela de login dividida.
8. Tokens de cor `brand` (azul `#1F4FD1`, na época; trocado para o verde `#006437` pelo M7, ADR-0011) prontos para a troca do ADR-0011; fontes locais Inter e Space Grotesk.
9. Tradução pt_BR; páginas de erro genéricas.
10. Seeds com empresas A e B; comandos `ehda:create-admin` e `ehda:create-company`.
11. CI no GitHub Actions igual ao do Photo Party (+ Pint e audits); scripts de deploy para o Hostinger.

### 1.2 Fora do M0 (vai para outros módulos)

| Item | Módulo |
|---|---|
| Cadastro de usuários pela empresa, convites, troca de role, tela Configurações | M6 (depende do ADR-0012) |
| Busca global e notificações da barra superior | M6 (dashboard) — no M0 ficam ocultas |
| Contadores do menu (editais pendentes, orçamentos, documentos) | M2/M3/M1 — o componente já aceita `badge` |
| CRUD web de empresas pelo admin da plataforma | A definir (pergunta P1); no M0 só CLI + lista somente leitura |
| Entrega de arquivos privados (`storage/app/private/companies/...`) e `GuardMediaNotFound` | M1 (documentos) |
| Troca do azul pelo verde | M7 (ADR-0011) |

### 1.3 ADRs envolvidos

| ADR | Status | Uso no M0 |
|---|---|---|
| 0001 Registrar decisões | Aceita | Decisões novas deste plano listadas na seção 9; nenhuma exige ADR novo, exceto se P6 (fuso UTC) for contestada. |
| 0002 Stack Photo Party | Aceita | Base de tudo. |
| 0003 Isolamento por `company_id` | Aceita | `BelongsToCompany`, policies, 404, UUID, testes A × B. |
| 0004 Status automático do edital | Aceita | Só a consequência "fuso configurável por empresa": chave `settings.timezone` em `companies`. |
| 0009 Responsivo sem perda de informação | Aceita | Breakpoints 600/1024, layout, alvos de 44 px, margens 32/24/16. |
| 0011 Verde Palmeiras | Aceita (implementação no M7) | Cores só via token `brand`; nenhuma cor de marca literal nas views. |
| 0014 Hostinger sem serviços externos | Aceita | Fila `database` + cron, fontes locais, SMTP Hostinger, scripts de deploy. |
| 0015 Processo com agentes | Aceita | Fluxo e definição de pronto. |
| **0012 Perfis Admin/Gestor/Operador** | **Aceita (depois desta data; hoje no código em `DefaultRoles`)** | Era "Proposta/BLOQUEADO" na época do plano. Hoje implementado no M6. |
| 0013 Suposições de UX | Aceita (aprovada por Jef em 2026-11-27) | Chaves `default_tax_pct` e `document_alert_days` de `settings` **não** entram no M0. |

### 1.4 Itens bloqueados

| ID | Item | Bloqueado por | O que o M0 entrega no lugar |
|---|---|---|---|
| B1 | Valores de role da empresa (`admin`, `manager`, `operator`) e a matriz de permissões da tela Configurações | ADR-0012 (na época, Proposta; hoje Aceita) | Coluna `users.role` (string 20) e enum `UserRole` com só dois casos: `platform_admin` e `member` (usuário de empresa, provisório, sem distinção de permissão). Policies com a estrutura pronta (checagem de empresa + ponto de extensão por ability), **sem** regra por perfil. |
| B2 | Qualquer teste "por perfil" (ADR-0012, consequências) | ADR-0012 | Nenhum. Fica listado no plano do M6. |
| B3 | `settings.default_tax_pct` e `settings.document_alert_days` | ADR-0013 (na época, Proposta; hoje Aceita) | `settings` é JSON; M0 só grava/valida `timezone`. |

Quando o ADR-0012 for aceito: migration de dados `member` → role escolhida (provavelmente `admin` para o primeiro usuário de cada empresa), novos casos no enum, regras nas policies e testes por perfil (M6).

---

## 2. Ambiente

**Nesta sessão o Packagist (`repo.packagist.org`) está bloqueado pela rede** (npm e GitHub funcionam). Não se instala nem se contorna nada aqui. Para executar o M0 é preciso:

| Requisito | Detalhe |
|---|---|
| PHP 8.3 CLI | extensões `mbstring`, `intl`, `pdo_mysql`, `pdo_sqlite`, `fileinfo`, `openssl`, `tokenizer`, `xml`, `ctype`, `bcmath` (não precisa de `gd`/`exif` no M0) |
| Composer 2 **com acesso ao Packagist** | `composer create-project laravel/laravel:^13` (ou copiar `composer.json` do PP, seção 3) e `composer install`. Rodar na máquina do Jef (Docker `hostinger-dev`) ou deixar o CI resolver. |
| Node 22 + npm 10 | `npm ci`, `npm run build`, `npx vitest run`. Funciona nesta sessão. |
| MySQL 8 / MariaDB (o do Hostinger) | Banco local `ehda` no Docker `hostinger-dev`; testes usam SQLite em memória. |
| Docker `hostinger-dev` | vhost `ehda.test` apontando para `public/` (ADR-0014). |
| GitHub | Repositório `jeffersonlv/EHDA` com Actions habilitado e permissão `contents: write` (commit do `public/build`). |
| Hostinger | Acesso SSH, PHP 8.3 em `/opt/alt/php83/usr/bin/php`, `composer` no servidor, chave de deploy (`~/.ssh/ehda_deploy`, host `github-ehda`), banco MySQL criado no hPanel, conta SMTP, cron a cada minuto. **Domínio ainda não definido** (P3). |
| Fontes | Arquivos woff2 de Inter (400/500/600/700) e Space Grotesk (500/600/700), subset latin, OFL — obtidos do pacote @fontsource por `npm pack` (sem virar dependência). Pedir aprovação (P7). |
| `composer audit` | Exige Packagist: roda no CI e na máquina local; aqui não roda (mesmo caso da SR-14 do PP). |

---

## 3. O que copiar/adaptar do Photo Party

Ação: **copiar** = arquivo igual, só troca de nomes (`account`→`company`, `photoparty`→`ehda`, `Photo Party`→`EHDA`); **adaptar** = mesma estrutura com mudanças descritas; **não copiar** = fica de fora de propósito.

### 3.1 Raiz e configuração

| Origem (PP:) | Destino (EHDA) | Ação |
|---|---|---|
| `composer.json` | `composer.json` | Adaptar: `name: uailabs/ehda`, descrição; remover `ext-gd` e `chillerlan/php-qrcode`; manter `laravel/framework ^13.17`, `laravel/tinker`, Pest 4, Pint, Pail, Collision, Mockery, Faker; `platform.php 8.3.0`. |
| `package.json` | `package.json` | Adaptar: remover `@napi-rs/canvas` e o script `demo:frames`; manter `@alpinejs/csp`, `tailwindcss ^3.4`, `vite`, `laravel-vite-plugin`, `postcss`, `autoprefixer`, `axios`, `vitest`, `concurrently`. |
| `phpunit.xml` | `phpunit.xml` | Adaptar: remover `PHOTOPARTY_PUBLIC_URL`; `APP_LOCALE=pt_BR`, `APP_TIMEZONE=UTC`, SQLite `:memory:`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`. |
| `.env.example` | `.env.example` | Adaptar: `APP_NAME=EHDA`, `APP_URL=http://ehda.test`, `APP_LOCALE=pt_BR`, `APP_FALLBACK_LOCALE=pt_BR`, `APP_FAKER_LOCALE=pt_BR`, `APP_TIMEZONE=UTC`, `DB_DATABASE=ehda`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `MAIL_FROM_ADDRESS` do domínio (P3), `SEED_PASSWORD`, `AUTH_TIMEBOX_US=600000`, `EHDA_LOGIN_ATTEMPTS=5`. |
| `.gitignore`, `.gitattributes`, `.editorconfig`, `.npmrc`, `.styleci.yml` | idem | Copiar (trocar `/photoparty` por `/ehda` no `.gitignore`). |
| `postcss.config.js` | idem | Copiar. |
| `tailwind.config.js` | idem | Adaptar (seção 6.1): tokens do protótipo EHDA, `screens` do ADR-0009; remover `indigo`, `flash`, fonte `display` Anton. |
| `vite.config.js` | idem | Adaptar: entradas só `resources/css/fonts.css`, `resources/css/app.css`, `resources/js/app.js`; manter bloco `test` do Vitest. |
| `config/auth.php` | idem | Copiar (`timebox_duration` = `AUTH_TIMEBOX_US`, 600 ms — SR-06). |
| `config/logging.php` | idem | Copiar (canal `security`, diário, 90 dias). |
| `config/photoparty.php` | `config/ehda.php` | Adaptar: só `rate_limits.login_attempts`, `seed_password`, `navigation` (seção 6.3), `default_timezone = America/Sao_Paulo`. |
| `bootstrap/app.php` | idem | Adaptar (seção 5.1). |
| `public/.htaccess` | idem | Copiar (SR-10/SR-11: `-Indexes`, bloqueio de arquivos ocultos, headers nos estáticos). |
| — | `public/robots.txt` | Novo: `Disallow: /`. |

### 3.2 Aplicação

| Origem (PP:) | Destino (EHDA) | Ação |
|---|---|---|
| `app/Models/Concerns/BelongsToAccount.php` | `app/Models/Concerns/BelongsToCompany.php` | Adaptar (seção 4.4). |
| `app/Models/Concerns/HasPublicUuid.php` | idem | Copiar (UUID v4 por `Str::uuid()`, `getRouteKeyName = uuid`). |
| `app/Models/Account.php` | `app/Models/Company.php` | Adaptar: só `name`, `legal_name`, `cnpj`, `settings`; `HasPublicUuid`; `users()`; `timezone()`; `storagePath()` = `companies/{uuid}`. Sem plano/trial. |
| `app/Models/User.php` | idem | Adaptar (seção 4.3): `company_id`, `role`, `active`, `last_login_at`; sem `MustVerifyEmail`, sem colunas de 2FA. |
| `app/Models/AuditLog.php` | idem | Adaptar: `account_id` → `company_id`. |
| `app/Enums/UserRole.php` | idem | Adaptar: casos `PlatformAdmin = 'platform_admin'` e `Member = 'member'` (B1). |
| `app/Services/AuditLogger.php` | idem | Copiar (remove chaves sensíveis de `meta`). |
| `app/Support/ProductionHardening.php` | idem | Copiar (SR-02/03/04). |
| `app/Notifications/QueuedResetPassword.php` | idem | Copiar (SR-06). |
| `app/Http/Middleware/SecurityHeaders.php` | idem | Adaptar: tirar o ramo `e/*`/`?t=` do Referrer-Policy; `Permissions-Policy` sem câmera e geolocalização (`camera=(), microphone=(), geolocation=(), payment=(), usb=()`); `img-src 'self' data:`; `media-src` removido. |
| `app/Http/Middleware/EnsureUserHasAccount.php` | `app/Http/Middleware/EnsureUserBelongsToCompany.php` | Adaptar (alias `company`). |
| `app/Http/Middleware/EnsureUserIsAdmin.php` | `app/Http/Middleware/EnsureUserIsPlatformAdmin.php` | Adaptar (alias `platform-admin`). |
| — | `app/Http/Middleware/EnsureUserIsActive.php` | Novo (seção 5.2). |
| `app/Http/Middleware/SetLocale.php`, `app/Http/Controllers/LocaleController.php` | — | **Não copiar**: interface só em pt_BR; elimina a superfície da SR-01 (open redirect). |
| `app/Http/Middleware/GuardMediaNotFound.php` | — | Não copiar no M0 (M1, entrega de documentos). |
| `app/Http/Middleware/EnsureAccountCanManageEvents.php` | — | Não copiar (regra de plano do PP). |
| `app/Http/Controllers/Auth/LoginController.php` | idem | Adaptar: grava `last_login_at`; auditoria com `company_id`. |
| `app/Http/Controllers/Auth/PasswordResetController.php` | idem | Adaptar: validação em Form Requests; mantém derrubar sessões (SR-05) e resposta igual exista ou não o e-mail. |
| `app/Http/Requests/LoginRequest.php` | idem | Adaptar: `Auth::attempt([... 'active' => true])`; mesma mensagem genérica para inativo e senha errada. |
| `app/Http/Controllers/Auth/RegisterController.php`, `EmailVerificationController.php`, `RegisterRequest.php` | — | Não copiar: não há autocadastro (o login diz "peça ao administrador da sua empresa"). |
| `app/Providers/AppServiceProvider.php` | idem | Adaptar: `ProductionHardening`, listener de `Lockout` → canal `security`, `Password::defaults` (min 10, letras maiúsculas/minúsculas, números, símbolos), rate limiters `login` e `password-reset`, `Model::shouldBeStrict(! production)`. Remover `register`, `screen`, `moderation`. |
| `app/Providers/GuestMediaServiceProvider.php` | — | Não copiar. |
| `app/Console/Commands/CreateAdmin.php` | `app/Console/Commands/CreateAdmin.php` | Adaptar: assinatura `ehda:create-admin {email} {--name=Administrador}`, role `platform_admin`, `company_id` nulo, mínimo 12 caracteres, auditoria. |
| — | `app/Console/Commands/CreateCompany.php` | Novo (seção 5.5). |
| `app/Policies/EventPolicy.php` (métodos `sameAccount`/`ownerOnly`) | `app/Policies/CompanyScopedPolicy.php` | Adaptar como classe base abstrata (seção 4.5). |
| `routes/console.php` | idem | Adaptar: só o `queue:work --stop-when-empty --max-time=50 --tries=3` a cada minuto. |
| `routes/web.php` | idem | Adaptar (seção 5.3). |
| `routes/admin.php` | idem | Adaptar: só `/admin` (lista de empresas). |

### 3.3 Front-end

| Origem (PP:) | Destino (EHDA) | Ação |
|---|---|---|
| `resources/views/components/layouts/base.blade.php` | idem | Copiar (`theme-color` = token `ink`). |
| `resources/views/components/layouts/app.blade.php` | idem | **Reescrever** a partir de `design/canvas/Main.dc.html` (estrutura de navegação diferente). Reaproveitar: skip link, `x-flash`, padrão `navMenu`. |
| `resources/views/components/layouts/guest.blade.php` | idem | Reescrever a partir de `design/canvas/Login.dc.html` (tela dividida). |
| `resources/views/components/{button,label,input-error,password-input,flash,confirm-form}.blade.php` | idem | Copiar e trocar classes de cor para os tokens EHDA. |
| `resources/views/components/logo.blade.php` | idem | Reescrever: quadrado `ink` 28 px com "E" + "EHDA" em Space Grotesk 700. |
| `resources/views/components/locale-switcher.blade.php` | — | Não copiar. |
| `resources/views/auth/{login,forgot-password,reset-password}.blade.php` | idem | Adaptar ao layout e textos do protótipo. |
| `resources/views/errors/minimal.blade.php` | idem | Copiar (sem `<style>` inline — SR-15), nome EHDA, link para `/`. |
| `resources/css/app.css` | idem | Adaptar: mesmas camadas `base/components`; classes `.input`, `.btn`, `.btn-primary`, `.card`, `.alert-*`, `.link`, `.field-label` com os tokens EHDA. |
| `resources/css/fonts.css` | idem | Adaptar: `@font-face` Inter 400/500/600/700 e Space Grotesk 500/600/700, `font-display: swap`, `/fonts/...`. |
| `public/fonts/LICENSE-inter.txt`, `inter-400.woff2`, `inter-700.woff2` | `public/fonts/` | Copiar; somar `inter-500/600` e `space-grotesk-500/600/700` + `LICENSE-space-grotesk.txt` (P7). |
| `resources/js/app.js` | idem | Adaptar: manter `passwordToggle`, `confirmSubmit`, `navMenu` (vira `navDrawer`); remover `geofenceForm`, `copyField` etc. |
| `resources/js/bootstrap.js` | idem | Copiar. |

### 3.4 Banco, testes, CI e deploy

| Origem (PP:) | Destino (EHDA) | Ação |
|---|---|---|
| `database/migrations/0001_01_00_000001_create_accounts_table.php` | `0001_01_01_000000_create_companies_table.php` | Adaptar (seção 4.1). |
| `database/migrations/0001_01_01_000000_create_users_table.php` | `0001_01_01_000001_create_users_table.php` | Adaptar. |
| `database/migrations/0001_01_01_000001_create_cache_table.php`, `..._000002_create_jobs_table.php` | `0001_01_01_000002_...`, `0001_01_01_000003_...` | Copiar (padrão Laravel). |
| `database/migrations/2026_11_16_000005_create_audit_logs_table.php` | `2026_11_27_000001_create_audit_logs_table.php` | Adaptar. |
| `database/factories/AccountFactory.php`, `UserFactory.php` | `CompanyFactory.php`, `UserFactory.php` | Adaptar (estados `platformAdmin()`, `inactive()`). |
| `database/seeders/DatabaseSeeder.php` | idem | Adaptar (seção 4.6). |
| `tests/Pest.php`, `tests/TestCase.php` | idem | Adaptar: helper `memberFor(?Company)` no lugar de `ownerFor`. |
| `tests/Feature/Tenancy/EventIsolationTest.php` | `tests/Feature/Tenancy/CompanyIsolationTest.php` | Adaptar sobre um model de teste (seção 7.2). |
| `tests/Feature/SecurityHeadersTest.php` | `tests/Feature/Security/SecurityHeadersTest.php` | Adaptar (Permissions-Policy sem câmera/geo). |
| `tests/Feature/Security/PreLaunchHardeningTest.php` | `tests/Feature/Security/ProductionHardeningTest.php` | Adaptar os testes aplicáveis (Host header, cookie secure, debug, sessões após reset, timebox, lockout no log, página de erro). |
| `tests/Feature/Auth/LoginTest.php` | `tests/Feature/Auth/LoginTest.php` + `PasswordResetTest.php` | Adaptar. |
| `tests/Feature/Admin/AdminAccessTest.php`, `AuditLogTest.php` | `tests/Feature/Admin/PlatformAdminAccessTest.php`, `tests/Feature/Audit/AuditLogTest.php` | Adaptar. |
| `tests/Feature/Console/CreateAdminTest.php` | idem | Adaptar. |
| `tests/Feature/I18n/TranslationParityTest.php` | `tests/Feature/I18n/TranslationKeysTest.php` | Adaptar: em vez de paridade pt_BR × en, confere que toda chave `__('...')` usada nas views existe em pt_BR. |
| `.github/workflows/build.yml` | idem | Adaptar (seção 8.1). |
| `deploy/install.sh`, `deploy/update.sh` | idem | Adaptar (seção 8.2). |
| `docs/SECURITY_REVIEW.md` | — | Referência para o agente `seguranca`; o EHDA terá o seu no M8. |
| `lang/pt_BR/{auth,passwords,validation,pagination}.php`, `lang/pt_BR.json` | idem | Copiar; revisar `validation.php` (atributos `cnpj`, `legal_name`). |
| `lang/pt_BR/app.php` | `lang/pt_BR/app.php` | Reescrever só com chaves do M0 (seção 6.5). |

---

## 4. Banco de dados, models e relações

Convenções (SPEC 4): nomes em inglês; `id` bigint interno; `uuid` v4 público e único; nada de ID sequencial em URL; migrations reversíveis (`down()` com `dropIfExists` na ordem inversa).

### 4.1 `companies` — `0001_01_01_000000_create_companies_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id` | bigIncrements | PK |
| `uuid` | uuid | `unique` |
| `name` | string(120) | nome fantasia, obrigatório |
| `legal_name` | string(190) | razão social, obrigatório |
| `cnpj` | char(14) | só os 14 caracteres, sem máscara, maiúsculo; `unique`. Aceita o **CNPJ alfanumérico** (vigente desde julho/2026) além do numérico (P8). |
| `settings` | json, nullable | M0 só usa `timezone` (padrão `America/Sao_Paulo`); demais chaves bloqueadas (B3) |
| `created_at`, `updated_at` | timestamps | |

Índices: `unique(uuid)`, `unique(cnpj)`, `index(name)`.

### 4.2 `users`, `password_reset_tokens`, `sessions` — `0001_01_01_000001_create_users_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id` | bigIncrements | PK |
| `uuid` | uuid | `unique` |
| `company_id` | foreignId nullable → `companies.id` | **`restrictOnDelete`** (empresa com usuários não é apagada por acidente; o PP usa cascade — mudança consciente). Nulo **somente** para `platform_admin`. |
| `name` | string(120) | |
| `email` | string(190) | `unique` global (login só por e-mail), gravado em minúsculas |
| `email_verified_at` | timestamp nullable | preenchido na criação (sem autocadastro); usado pelos convites do M6 |
| `password` | string | cast `hashed` |
| `role` | string(20) | `default 'member'`; valores do enum `UserRole` (B1) |
| `active` | boolean | `default true` |
| `last_login_at` | timestamp nullable | atualizado no login |
| `remember_token` | rememberToken | |
| `created_at`, `updated_at` | timestamps | |

Índices: `unique(uuid)`, `unique(email)`, `index(company_id, active)`, `index(role)`.

`password_reset_tokens` (email PK, token, created_at) e `sessions` (id PK, `user_id` index, ip_address, user_agent, payload, `last_activity` index): iguais ao PP/Laravel.

Invariante (no model, com teste): `role = platform_admin` ⇔ `company_id` nulo. Gravar diferente lança `LogicException`.

Colunas de 2FA do PP **não** entram (YAGNI; ver P9).

### 4.3 `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`

Padrão Laravel, copiados do PP (necessários para `CACHE_STORE=database` e fila `database`).

### 4.4 `audit_logs` — `2026_11_27_000001_create_audit_logs_table.php`

| Coluna | Tipo | Regras |
|---|---|---|
| `id` | bigIncrements | |
| `user_id` | foreignId nullable → `users.id` | `nullOnDelete` |
| `company_id` | foreignId nullable → `companies.id` | `nullOnDelete` |
| `action` | string(80) | ex.: `auth.login` |
| `subject_type` | string nullable | classe do model |
| `subject_id` | unsignedBigInteger nullable | |
| `meta` | json nullable | nunca senha/token (limpo pelo `AuditLogger`) |
| `ip` | string(45) nullable | |
| `created_at` | timestamp `useCurrent` | sem `updated_at` (append-only) |

Índices: `index(company_id, created_at)`, `index(subject_type, subject_id)`, `index(user_id, created_at)`, `index(action)`.

Ações registradas no M0: `auth.login`, `auth.login_failed` (meta: `email_hash` SHA-256), `auth.logout`, `auth.password_reset`, `auth.inactive_session_ended`, `platform.admin_created`, `platform.company_created`. (Pedido de link de reset **não** é auditado com e-mail em claro.)

### 4.5 Models e relações

| Model | Traits | Relações | Observações |
|---|---|---|---|
| `Company` | `HasFactory`, `HasPublicUuid` | `users(): HasMany` | **Não** usa `BelongsToCompany` (é o tenant). `$fillable = ['name','legal_name','cnpj']`; `settings` só por método `updateSettings()` com chaves permitidas. Mutator normaliza CNPJ (tira máscara, maiúsculo). `timezone(): string`. `storagePath(): 'companies/{uuid}'`. |
| `User` | `HasFactory`, `HasPublicUuid`, `Notifiable` | `company(): BelongsTo` | **Não** usa `BelongsToCompany` (igual ao PP: o provider de auth carrega o usuário antes do escopo). `$fillable = ['name','email','password']`; `company_id`, `role`, `active` nunca mass-assignable. Métodos: `isPlatformAdmin()`, `belongsToCompanyId(?int)`, `homeRoute()`, `sendPasswordResetNotification()` → `QueuedResetPassword`. Casts: `role` → `UserRole`, `active` bool, `last_login_at` datetime. A listagem de usuários por empresa (M6) usará escopo explícito. |
| `AuditLog` | — | `user()`, `company()` | `UPDATED_AT = null`; `record()` estático igual ao PP. Não usa `BelongsToCompany`: escrito pelo sistema; leitura definida em M6/M8 (P12). |

### 4.6 Trait `BelongsToCompany` (espelho de `BelongsToAccount`)

Mesmo comportamento do PP, com estas regras:

1. **Escopo global `company`**: usuário autenticado com `company_id` → `where companies_column = user.company_id`. Usuário autenticado **sem** `company_id` → `whereRaw('1 = 0')` **inclusive o `platform_admin`** (diferença do PP, decisão D4: o admin da plataforma não enxerga dados de empresa pelo escopo; telas de plataforma que precisarem disso usam `withoutGlobalScope('company')` de forma explícita e auditável).
2. Sem usuário autenticado (fila, cron, comandos): sem filtro — como no PP. Jobs e comandos devem usar o escopo local `forCompany(Company|int $company)` (novo), exigido pelo ADR-0003 ("jobs filtram por empresa explicitamente").
3. `creating`: preenche `company_id` com a empresa do usuário; se vier outro valor, lança `LogicException('Tentativa de gravar registro em outra empresa.')`.
4. `initializeBelongsToCompany()`: remove `company_id` de `$fillable` em tempo de execução.
5. `company(): BelongsTo`.
6. **Não** trazer `includeSystemRecords` (não há registros de sistema no EHDA; volta só com ADR se precisar).

`HasPublicUuid`: copiado sem mudança.

### 4.7 Policies

- `App\Policies\CompanyScopedPolicy` (abstrata), base de toda policy de recurso de empresa a partir do M1:
  - `viewAny(User)`: `true` só se `company_id` não nulo.
  - `protected sameCompany(User, Model): ?Response` → `null` se mesmo `company_id`, senão `Response::denyAsNotFound()` (**404**).
  - `protected roleAllows(User, string $ability): ?Response` → **no M0 devolve `null` sempre** (ponto de extensão da matriz do ADR-0012, bloqueada — B1). Documentar no PHPDoc que nenhuma regra por perfil pode ser escrita até o ADR ser aceito.
  - Métodos padrão `view/update/delete(User, Model)`: `sameCompany() ?? roleAllows() ?? allow`.
- `App\Policies\CompanyPolicy` (model `Company`): `view(User, Company)` → própria empresa permite, outra → 404. `update` não existe no M0 (tela Configurações é M6).
- Sem `Gate::before` para o admin da plataforma (nenhum "superusuário" implícito).

### 4.8 Seeds e factories

- `CompanyFactory`: nome/razão social pt_BR, CNPJ válido gerado (dígitos verificadores corretos), `settings.timezone = America/Sao_Paulo`.
- `UserFactory`: `company_id` = `Company::factory()`, role `member`, `active = true`, `email_verified_at = now()`; estados `platformAdmin()` (company_id nulo, role `platform_admin`), `inactive()`.
- `DatabaseSeeder` (idempotente, `updateOrCreate` por e-mail/CNPJ):
  - **Recusa rodar em produção** (`app()->isProduction()` → aborta com mensagem; produção usa os comandos `ehda:create-*`).
  - Empresa A: "Alvorada Comércio e Serviços Ltda" (nome do protótipo), usuários `a1@empresa-a.test`, `a2@empresa-a.test`.
  - Empresa B: "Boa Vista Suprimentos Ltda", usuários `b1@empresa-b.test`, `b2@empresa-b.test`.
  - Um usuário inativo na empresa A (`inativo@empresa-a.test`) para testar o bloqueio.
  - Admin da plataforma `admin@ehda.test`.
  - Senha de todos: `env('SEED_PASSWORD')` (via `config('ehda.seed_password')`); sem valor → aborta.

### 4.9 Validação de CNPJ

`App\Rules\Cnpj` (reutilizada no M1 para fornecedores): aceita com ou sem máscara, 14 caracteres, 12 primeiros alfanuméricos `[0-9A-Z]` e 2 dígitos verificadores numéricos (módulo 11 sobre `ord(c) - 48`, que coincide com o cálculo antigo para CNPJ só numérico); rejeita sequências repetidas.

---

## 5. Rotas, controllers, requests e middlewares

### 5.1 `bootstrap/app.php`

- `withRouting`: `web` = `routes/web.php`, `commands` = `routes/console.php`, `health: '/up'`, `then:` carrega arquivos de módulo na ordem `['admin']` (M1+ acrescenta `public-bodies`, `suppliers`… — um arquivo por módulo, como no PP).
- `withMiddleware`: `append(SecurityHeaders)` (todas as respostas, inclusive erros); `web(append: [EnsureUserIsActive])`; aliases `company` → `EnsureUserBelongsToCompany`, `platform-admin` → `EnsureUserIsPlatformAdmin`; `redirectGuestsTo('login')`; `redirectUsersTo(fn) => user->homeRoute()`.
- `withExceptions`: `dontFlash` de `current_password`, `password`, `password_confirmation`, `token`; JSON só para `expectsJson()`.

### 5.2 Middlewares

| Classe | Alias | Regra |
|---|---|---|
| `SecurityHeaders` | global | CSP `default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'` (+ servidor Vite só em `local` com `public/hot`); HSTS `max-age=31536000; includeSubDomains`; `X-Frame-Options: DENY`; `X-Content-Type-Options: nosniff`; `Referrer-Policy: strict-origin-when-cross-origin`; `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()`; `Cross-Origin-Opener-Policy: same-origin`; remove `X-Powered-By`. |
| `EnsureUserIsActive` | grupo `web` | Usuário autenticado com `active = false` (ou empresa inexistente para quem não é platform admin) → logout, invalida sessão, audita `auth.inactive_session_ended`, redireciona ao login com mensagem genérica. |
| `EnsureUserBelongsToCompany` | `company` | `company_id` nulo ou empresa inexistente → **404**. |
| `EnsureUserIsPlatformAdmin` | `platform-admin` | Não é `platform_admin` → **404** (não revela a área). |

### 5.3 Rotas do M0

| Método | URI | Nome | Middleware | Controller@ação |
|---|---|---|---|---|
| GET | `/` | `home` | `web` | `HomeController` (invokable): convidado → `login`; autenticado → `homeRoute()` |
| GET | `/login` | `login` | `guest` | `Auth\LoginController@create` |
| POST | `/login` | — | `guest`, `throttle:login` | `Auth\LoginController@store` |
| POST | `/logout` | `logout` | `auth` | `Auth\LoginController@destroy` |
| GET | `/forgot-password` | `password.request` | `guest` | `Auth\PasswordResetController@request` |
| POST | `/forgot-password` | `password.email` | `guest`, `throttle:password-reset` | `Auth\PasswordResetController@email` |
| GET | `/reset-password/{token}` | `password.reset` | `guest` | `Auth\PasswordResetController@edit` |
| POST | `/reset-password` | `password.store` | `guest`, `throttle:password-reset` | `Auth\PasswordResetController@update` |
| GET | `/dashboard` | `dashboard` | `auth`, `company` | `DashboardController` (invokable; página vazia "Dashboard" com data do dia e estado vazio — indicadores no M6) |
| GET | `/admin` | `admin.dashboard` | `auth`, `platform-admin` | `Admin\DashboardController` (invokable; lista paginada de empresas: nome, CNPJ formatado, nº de usuários, criada em — somente leitura) |
| GET | `/up` | — | framework | health check |

Rate limiters (`AppServiceProvider`): `login` 20/min por IP; limite fino no `LoginRequest` = `config('ehda.rate_limits.login_attempts')` (5) por e-mail+IP, 60 s; `password-reset` 5/min por IP. `Lockout` → canal `security` com IP e hash do e-mail.

Grupos preparados para os próximos módulos (comentados em `routes/web.php`, como no PP): `Route::middleware(['auth','company'])->scopeBindings()->group(...)` com parâmetros por `uuid`.

### 5.4 Form Requests

| Classe | Campos e regras |
|---|---|
| `LoginRequest` | `email` required, email, max 190; `password` required, string, max 200; `remember` boolean. `authenticate()`: throttle e-mail+IP, `Auth::attempt(['email' => lower(email), 'password', 'active' => true], remember)`; falha → `auth.failed` (mesma mensagem para inexistente, senha errada e inativo) + auditoria `auth.login_failed`. |
| `ForgotPasswordRequest` | `email` required, email, max 190. |
| `ResetPasswordRequest` | `token` required string; `email` required email max 190; `password` required, string, max 200, `confirmed`, `Password::defaults()`. |

Login de sucesso: `session()->regenerate()`, `last_login_at = now()` (via `forceFill`), auditoria `auth.login`, `redirect()->intended(homeRoute())`. "Manter conectado": cookie de lembrete do Laravel (P5).

### 5.5 Comandos Artisan

| Comando | Comportamento |
|---|---|
| `ehda:create-admin {email} {--name=Administrador}` | Igual ao PP `CreateAdmin`: senha por `secret()` duas vezes, mínimo 12, não promove usuário que pertence a empresa, audita `platform.admin_created`. |
| `ehda:create-company {--name=} {--legal-name=} {--cnpj=} {--admin-email=} {--admin-name=}` | Pergunta o que faltar; valida com `Cnpj` e unicidade; cria `Company` + primeiro usuário (`member`, ativo, verificado, senha aleatória descartada) em transação; envia link de redefinição de senha (fila) para o usuário definir a senha; audita `platform.company_created`. |

---

## 6. Telas e layout

Referências: `design/canvas/Login.dc.html`, `Main.dc.html`, `Configuracoes.dc.html` (estrutura de casca), `Resp01Login`, `Resp02Main`, `Resp21Configuracoes`, `RespPrincipios.dc.html` e `design/prototipo/EHDA-prototipo-navegavel.html` (alternar 390/768/1440). O CSS do protótipo usa container queries; no Blade usamos os breakpoints Tailwind equivalentes.

### 6.1 Tokens (`tailwind.config.js`)

`screens` (ADR-0009): `sm: '600px'` (tablet), `md: '768px'`, `lg: '1024px'` (desktop), `xl: '1280px'`, `2xl: '1440px'`.

Cores tiradas do protótipo (todas as views usam **só** estes nomes; nenhuma cor hexadecimal literal em Blade — há teste):

| Token | Valor | Uso no protótipo |
|---|---|---|
| `brand.50` | `#EAF0FE` | fundo do item ativo do menu |
| `brand.100` | `#DCE5FB` | realces suaves |
| `brand.200` | `#BFD0F8` | borda de aba ativa |
| `brand.600` (`DEFAULT`) | `#1F4FD1` | botão primário, foco |
| `brand.700` | `#1A3FA8` | links, texto do item ativo |
| `brand.800` | `#122E7C` | hover de link |
| `ink.DEFAULT` / `ink.soft` / `ink.muted` | `#151A23` / `#2C3340` / `#566070` | texto principal, itens do menu, textos secundários |
| `line.DEFAULT` / `line.soft` | `#DFE3E8` / `#ECEEF2` | bordas |
| `canvas` / `surface.alt` | `#F4F5F7` / `#F7F8FA` | fundo da página, rodapé de diálogo |
| `warning.bg/fg/border/strong` | `#FFF0E2` / `#8F3604` / `#F6C49B` / `#B44A0B` | "pendente" (laranja continua distinto — ADR-0011) |
| `success.bg/fg/border` | `#E2F4EA` / `#0D6340` / `#A9DCC0` | "Ativo"/"Venceu" — **separado de `brand`** para o verde da marca no M7 não se confundir |
| `danger.bg/fg/border` | `#FCEAEA` / `#9B2121` / `#F1B9B9` | erros |

`brand.300/400/500/900/950`: interpolar a partir de `#1F4FD1` (o `dev-frontend` gera a escala; só os valores acima vêm do protótipo). A troca do ADR-0011 será alterar **apenas** o objeto `brand` (e o `theme-color`, que também lê o token) — critério de aceite C13.

`fontFamily`: `sans` = Inter + fallbacks de sistema; `display` = Space Grotesk + Inter. `minHeight/minWidth.touch = 2.75rem` (44 px). `boxShadow.bar` = `0 -4px 12px rgba(17,22,32,.05)` (nav inferior).

### 6.2 Componentes Blade

`resources/views/components/`:
- `layouts/base.blade.php` (html, head, `@vite`, `meta robots noindex`, `csrf-token`).
- `layouts/guest.blade.php` (login dividido).
- `layouts/app.blade.php` (área da empresa).
- `layouts/admin.blade.php` (área da plataforma: mesma casca, menu só "Empresas", rótulo "Administração da plataforma").
- `nav/sidebar.blade.php`, `nav/topbar.blade.php`, `nav/mobile-bar.blade.php`, `nav/bottom-nav.blade.php`, `nav/drawer.blade.php`, `nav/item.blade.php` (props `route`, `label`, `icon`, `badge`, `active`).
- `icon.blade.php` (SVG inline por nome, traçados copiados do canvas; `aria-hidden`).
- `logo.blade.php`, `page-header.blade.php` (h1 + subtítulo + slot de ações), `button.blade.php`, `label.blade.php`, `input-error.blade.php`, `password-input.blade.php`, `flash.blade.php`, `confirm-form.blade.php`.

Views: `auth/login`, `auth/forgot-password`, `auth/reset-password`, `dashboard`, `admin/dashboard`, `errors/minimal` (+ `errors/404`, `419`, `429`, `500`, `503` estendendo `minimal`).

### 6.3 Navegação (configurável)

`config/ehda.php` → `navigation`: lista ordenada de itens `{route, label (chave lang), icon, bottom (bool)}` na ordem do protótipo: Dashboard (`dashboard`, bottom), Editais (`tenders.index`, bottom), Órgãos públicos (`public-bodies.index`), Fornecedores (`suppliers.index`), Produtos e segmentos (`products.index`), Orçamentos (`quotes.index`, bottom), Calculadora (`price-simulations.index`), Documentações (`documents.index`, bottom, rótulo curto "Documentos" na nav inferior), Configurações (`settings.index`, separada por borda no menu lateral).

Regra: **item cuja rota não existe (`Route::has`) não é exibido** — no M0 aparece só Dashboard; cada módulo "acende" o seu item ao registrar a rota. Contadores: prop `badge` (nulo no M0).

### 6.4 Comportamento por largura

| Elemento | 390 px (celular, < 600) | 768 px (tablet, 600–1023) | 1440 px (desktop, ≥ 1024) |
|---|---|---|---|
| Menu lateral (`aside`, 232 px, fundo branco, borda direita) | oculto | oculto | visível, `aria-label="Menu principal"`, item ativo `brand.50`/`brand.700`, `aria-current="page"` |
| Barra superior desktop | oculta | oculta | visível: "Empresa" + nome da empresa à esquerda; à direita avatar com iniciais, nome e rótulo do perfil, menu com "Sair" (POST). Busca e notificações **não** aparecem no M0. |
| Barra móvel (`sticky top`) | visível: botão menu (44 px), logo, botão conta; 2ª linha com empresa e "nome · perfil"; padding 16 px | igual, padding 24 px | oculta |
| Navegação inferior (`sticky bottom`, `aria-label="Navegação principal"`) | visível: itens `bottom` existentes + "Menu"; colunas = nº de itens; alvo ≥ 44 px | igual | oculta |
| Gaveta (drawer) | `role="dialog"`, `aria-modal`, fecha em Esc, no botão e no fundo; mostra usuário, empresa e todos os itens do menu | igual | não usada |
| Margem da página | 16 px | 24 px | 32 px (largura máx. 1504 px) |
| Login | painel escuro (`ink`) com logo e frase em cima, formulário abaixo, padding 28/32 × 16 | painel em cima (padding 32 × 24), formulário abaixo | duas colunas: painel 420 px base + formulário centralizado |
| Campos/botões | 1 coluna, altura mínima 44 px | 2 colunas onde houver grade, 44 px | normal (38–40 px permitido no desktop, como no protótipo) |

Acessibilidade: link "Pular para o conteúdo"; foco visível (`ring-brand-600`); textos ≥ 16 px de qualquer borda (ADR-0009); `lang="pt-BR"`.

Alpine (`resources/js/app.js`, build CSP: lógica só em `Alpine.data`): `navDrawer` (open/close/toggle, Esc, devolve foco ao botão, `aria-expanded`), `userMenu` (dropdown do topo), `passwordToggle`, `confirmSubmit`. Testes Vitest de contrato em `tests/js/app-contract.test.js` (copiar a ideia de PP: `tests/js/app-contract.test.js`).

### 6.5 Tradução

- `config/app.php`: `locale = pt_BR`, `fallback_locale = pt_BR`, `faker_locale = pt_BR`.
- `lang/pt_BR/app.php`: `name`, `nav.*` (dashboard, tenders, public_bodies, suppliers, products, quotes, calculator, documents, documents_short, settings, menu, open_menu, close_menu, skip, logout, account), `auth.*` (login_title "Entrar", login_hint "Use o e-mail cadastrado pela sua empresa.", remember "Manter conectado", forgot "Esqueci minha senha", no_access "Não tem acesso? Peça ao administrador da sua empresa para enviar um convite.", brand_headline, brand_text, reset_*), `roles.*` (`platform_admin` "Administrador da plataforma", `member` "Usuário"), `layout.company` "Empresa", `dashboard.*`, `inactive_session`.
- `lang/pt_BR/admin.php`: textos da lista de empresas.
- `lang/pt_BR/{auth,passwords,validation,pagination}.php` e `lang/pt_BR.json`: copiados do PP.
- Datas: `Carbon::setLocale('pt_BR')`; formato `d/m/Y` e `H:i`, convertidas para `company->timezone()` na exibição.

---

## 7. Testes obrigatórios (Pest 4)

Convenção do PP: descrições `it('...')` em inglês, `RefreshDatabase` em `Feature`. Criar registros das outras empresas **antes** de `actingAs()` (o hook de criação recusa outra empresa).

### 7.1 Auth — `tests/Feature/Auth/`

`LoginTest.php`
- `it('renders the login page in pt_BR')`
- `it('logs in with valid credentials and redirects company users to the dashboard')`
- `it('redirects the platform admin to the admin area after login')`
- `it('regenerates the session id on login')`
- `it('updates last_login_at on login')`
- `it('rejects invalid credentials with a generic message')`
- `it('rejects inactive users with the same generic message')`
- `it('throttles login attempts per email and IP')`
- `it('throttles login attempts per IP across different emails')`
- `it('logs out, invalidates the session and regenerates the CSRF token')`
- `it('only accepts logout via POST')`
- `it('redirects authenticated users away from guest pages')`
- `it('ends the session of a user deactivated while logged in')`

`PasswordResetTest.php`
- `it('sends the reset link without revealing whether the email exists')`
- `it('queues the reset e-mail')`
- `it('resets the password with a valid token')`
- `it('rejects weak passwords on reset')`
- `it('rejects an invalid or expired token')`
- `it('throttles password reset requests')`

### 7.2 Isolamento A × B — `tests/Feature/Tenancy/CompanyIsolationTest.php`

O M0 não tem model de negócio; o teste usa um **model de teste** `Tests\Fixtures\Models\Probe` (tabela `probes` criada no `beforeEach` com `Schema::create`: id, uuid, company_id, name), com `BelongsToCompany` + `HasPublicUuid`, `Tests\Fixtures\Policies\ProbePolicy extends CompanyScopedPolicy`, e rotas de teste registradas no `beforeEach` (`/_test/probes`, `/_test/probes/{probe}` GET/PUT/DELETE) com `auth`, `company`, `scopeBindings` e `authorize()`.

- `it('lists only records of the authenticated company')`
- `it('returns 404 when accessing a record of another company')` — dataset: view, update, delete; confere que o registro da B não mudou.
- `it('denies with 404 at the policy level even if the global scope is bypassed')` — `Gate::inspect` com status 404 para view/update/delete.
- `it('applies the company global scope to queries')` — `count`, `find`, `where('uuid')`, `withoutGlobalScopes()->count()`.
- `it('fills company_id from the authenticated user and ignores company_id from the request')`
- `it('refuses to save a record into another company while authenticated')` — `LogicException`.
- `it('removes company_id from fillable even if a model declares it')`
- `it('returns nothing to a platform admin through the company scope')` (decisão D4)
- `it('does not filter without an authenticated user and filters with forCompany()')`
- `it('uses random UUID v4 public keys in URLs')`
- `it('shows only the own company name in the layout')` — usuário A no `/dashboard` vê "Alvorada…" e não vê o nome da B.
- `it('denies viewing another company through CompanyPolicy with 404')`

### 7.3 Acesso por área — `tests/Feature/Access/`

`CompanyAreaAccessTest.php`
- `it('redirects guests to login')`
- `it('returns 404 on the company area for the platform admin')`
- `it('lets company users open the dashboard')`

`tests/Feature/Admin/PlatformAdminAccessTest.php`
- `it('returns 404 on every /admin route for company users')`
- `it('lets the platform admin open the admin dashboard')`
- `it('lists companies with user counts and paginates')`

`tests/Feature/Models/UserRoleInvariantTest.php`
- `it('requires company_id to be null exactly for platform admins')`
- `it('never mass assigns company_id, role or active')`

### 7.4 Segurança — `tests/Feature/Security/`

`SecurityHeadersTest.php`
- `it('sends the security headers')` — dataset: `/login`, `/dashboard` (autenticado), página 404; confere CSP sem `unsafe-inline`/`unsafe-eval`, `frame-ancestors 'none'`, HSTS, `DENY`, `nosniff`, Referrer-Policy, Permissions-Policy com `camera=()` e `geolocation=()`, sem `X-Powered-By`.

`ProductionHardeningTest.php` (adaptado de PP: `tests/Feature/Security/PreLaunchHardeningTest.php`)
- `it('builds the password reset link from APP_URL, never from the Host header, in production')`
- `it('forces secure session cookies and disables debug in production')`
- `it('leaves the local environment untouched')`
- `it('logs out every other session of the user after a password reset')`
- `it('time-boxes login and password reset longer than a bcrypt hash')`
- `it('writes login lockouts to the security log without credentials')`
- `it('renders a generic error page without inline styles or stack traces')`
- `it('rejects POST requests without a CSRF token')`

### 7.5 Auditoria — `tests/Feature/Audit/AuditLogTest.php`
- `it('records login, failed login, logout and password reset with company_id and ip')`
- `it('stores only a hash of the email on failed login')`
- `it('strips sensitive keys from meta')`

### 7.6 Console e seeds
`tests/Feature/Console/CreateAdminTest.php`
- `it('creates a verified platform admin without company using a hidden password prompt')`
- `it('rejects mismatched or short passwords')`
- `it('does not turn a company user into a platform admin')`

`tests/Feature/Console/CreateCompanyTest.php`
- `it('creates a company and its first user and queues a password reset link')`
- `it('rejects an invalid or duplicated CNPJ')`
- `it('accepts an alphanumeric CNPJ')`

`tests/Feature/Seeders/DatabaseSeederTest.php`
- `it('seeds companies A and B with their users and a platform admin')`
- `it('is idempotent')`
- `it('refuses to run in production')`

### 7.7 Unidade e arquitetura
`tests/Unit/Rules/CnpjTest.php`
- `it('accepts valid numeric CNPJs with and without mask')`
- `it('accepts valid alphanumeric CNPJs')`
- `it('rejects wrong check digits, wrong length and repeated sequences')`

`tests/Arch/ArchitectureTest.php` (arch do Pest)
- `arch('models outside the allowlist use BelongsToCompany and HasPublicUuid')` — allowlist: `Company`, `User`, `AuditLog`.
- `arch('controllers do not use the DB facade')`
- `arch('no debugging functions are left')` (`dd`, `dump`, `ray`, `var_dump`)
- `arch('policies of company resources extend CompanyScopedPolicy')` — exceto `CompanyPolicy`.

### 7.8 Interface e tradução
`tests/Feature/Layout/NavigationTest.php`
- `it('renders the sidebar, the mobile bar and the bottom navigation with their aria labels')`
- `it('marks the current page with aria-current')`
- `it('hides navigation items whose routes do not exist yet')`
- `it('shows the user name, role label and company name')`

`tests/Feature/Layout/DesignTokensTest.php`
- `it('uses no literal hex colors in Blade views')` — varre `resources/views/**/*.blade.php` procurando `#[0-9a-fA-F]{3,8}\b` em atributos/classes.
- `it('never uses unescaped Blade output')` — nenhum `{!!` em `resources/views`.

`tests/Feature/I18n/TranslationKeysTest.php`
- `it('has every translation key used in views in pt_BR')`

`tests/js/app-contract.test.js` (Vitest)
- `navDrawer opens, closes on Escape and exposes aria-expanded`
- `passwordToggle switches the input type`

---

## 8. CI e deploy

### 8.1 `.github/workflows/build.yml` (de PP: `.github/workflows/build.yml`)

Mesma estrutura (`on: push main` + `workflow_dispatch`, `permissions: contents: write`, jobs `test` → `build` que commita `public/build` com a mensagem `build: compile assets` e a guarda contra laço). Mudanças:
- Extensões PHP: `intl, mbstring, pdo_sqlite, fileinfo` (sem `gd/zip/exif`).
- Passos adicionais no `test`: `vendor/bin/pint --test`, `composer audit --locked`, `npm audit --audit-level=high` (definição de pronto do ADR-0015).
- `npx vitest run`.
- `concurrency: group: build-${{ github.ref }}, cancel-in-progress: true`.

### 8.2 `deploy/` (de PP: `deploy/install.sh` e `deploy/update.sh`)

- Variáveis no topo: `DOMAIN` (P3, ex.: `ehda.uailabs.net`), `APP="$HOME/domains/$DOMAIN/ehda"`, `PHP=/opt/alt/php83/usr/bin/php`, `REPO=git@github-ehda:jeffersonlv/EHDA.git`.
- `install.sh`: igual ao PP (release `ehda-release.tar.gz`, `.env` de `~/ehda.env` com `chmod 600`, preserva `storage/`, `public_html` → link para `ehda/public`, `key:generate` se faltar, `migrate --force`, caches). **Sem seeders** em produção. Cria o admin com `ehda:create-admin` se não houver `platform_admin`. Imprime a linha do cron.
- `update.sh`: igual ao PP, com a recomendação SR-16 já aplicada: aceita **tag** (`update.sh v0.1.0` → `git fetch --tags` + checkout da tag); `main` só como emergência. Confere `public/build/manifest.json`, `artisan down/up`, `composer install --no-dev --optimize-autoloader`, `migrate --force`, caches, `queue:restart`.
- Cron (hPanel, a cada minuto): `/opt/alt/php83/usr/bin/php ~/domains/$DOMAIN/ehda/artisan schedule:run`.
- `docs/deploy.md` **não** será criado; instruções ficam no cabeçalho dos scripts (como no PP).

---

## 9. Decisões técnicas deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | Enum `UserRole` provisório com `platform_admin` e `member` | Atende "campo `role` sem a matriz" (B1) sem antecipar os valores do ADR-0012. |
| D2 | Sem autocadastro e sem verificação de e-mail no M0 | Usuários nascem pelo seed, por comando ou (M6) por convite. |
| D3 | `users.company_id` com `restrictOnDelete` | Evita apagar todos os usuários de uma empresa por acidente. |
| D4 | Escopo `BelongsToCompany` nega tudo também ao `platform_admin` | Nega por padrão; acesso de plataforma a dados de empresa só explícito (`withoutGlobalScope`). Diferença consciente do PP. |
| D5 | Escopo local `forCompany()` para jobs e comandos | ADR-0003: jobs filtram por empresa explicitamente. |
| D6 | Sem `SetLocale`/`LocaleController` | Interface só pt_BR; remove a superfície da SR-01 do PP. |
| D7 | `APP_TIMEZONE=UTC` no banco; exibição no fuso da empresa (`settings.timezone`) | Multi-empresa com fuso configurável (ADR-0004). PP usa `America/Sao_Paulo` porque é monoconta. **Confirmar (P6).** |
| D8 | Breakpoints Tailwind `sm=600`, `lg=1024` | Iguais aos do ADR-0009. |
| D9 | Itens de menu aparecem só quando a rota existe | Nada de link quebrado entre módulos; cada módulo acende o seu item. |
| D10 | Cores só por token; teste proíbe hexadecimal nas views; `success` separado de `brand` | Troca do ADR-0011 em um lugar só, sem confundir o verde da marca com o verde de status. |
| D11 | Model de teste (`Probe`) para provar o isolamento no M0 | Não há model de negócio ainda; o teste valida trait, policy base, binding por UUID e 404. |
| D12 | CI com Pint, `composer audit` e `npm audit` | Definição de pronto do ADR-0015 automatizada. |
| D13 | `update.sh` por tag | Fecha a SR-16 do PP desde o início. |
| D14 | `Rule Cnpj` aceita CNPJ alfanumérico | Formato vigente desde julho/2026; reaproveitada no M1. |

---

## 10. Critérios de aceite (verificáveis)

| # | Critério | Como verificar |
|---|---|---|
| C1 | Todos os testes passam | `php artisan test` verde; inclui `tests/Feature/Tenancy/CompanyIsolationTest.php` e `tests/Feature/Security/*`; `npx vitest run` verde. |
| C2 | Estilo | `vendor/bin/pint --test` sem pendências. |
| C3 | Dependências | `composer audit` e `npm audit --audit-level=high` sem vulnerabilidade alta (no CI). |
| C4 | Migrations reversíveis | `php artisan migrate:fresh && php artisan migrate:rollback --step=99 && php artisan migrate` sem erro (MySQL local). |
| C5 | Seeds | `php artisan migrate:fresh --seed` cria 2 empresas, 5 usuários de empresa (1 inativo) e 1 admin; rodar `db:seed` de novo não duplica; com `APP_ENV=production` aborta. |
| C6 | Login | Usuário da empresa A entra e cai em `/dashboard`; admin cai em `/admin`; usuário inativo recebe a mesma mensagem de senha errada (`auth.failed`: "E-mail ou senha incorretos."); 6ª tentativa errada em 1 min → mensagem de throttle. |
| C7 | Isolamento | Usuário A não vê o nome da empresa B em nenhuma página; admin da plataforma recebe 404 em `/dashboard`; usuário de empresa recebe 404 em `/admin`. |
| C8 | Reset de senha | "Esqueci minha senha" mostra a mesma mensagem para e-mail existente e inexistente; o e-mail vai para a tabela `jobs`; link redefine e derruba as outras sessões. |
| C9 | Headers | `curl -sI http://ehda.test/login` mostra CSP sem `unsafe-*`, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; sem `X-Powered-By`. |
| C10 | Auditoria | Após login, falha, logout e reset existem linhas em `audit_logs` com `company_id` e `ip`; nenhuma coluna contém senha ou e-mail em claro na falha. |
| C11 | Layout responsivo | QA confere login, dashboard e admin em **390, 768 e 1440 px** contra `design/prototipo`: menu lateral só ≥ 1024; barra superior + navegação inferior + gaveta abaixo de 1024; margens 16/24/32; alvos ≥ 44 px abaixo de 1024; nenhum texto a menos de 16 px da borda; nenhuma rolagem horizontal. |
| C12 | Sem recursos externos | DevTools/aba Rede em `/login` e `/dashboard`: todas as requisições para o próprio domínio (fontes em `/fonts/`); console sem violação de CSP. |
| C13 | Troca de cor em um lugar | Trocar `brand.600` em `tailwind.config.js` para um valor qualquer e `npm run build` muda botão, link e item ativo; `DesignTokensTest` verde (nenhum hex nas views). Reverter depois. |
| C14 | Tradução | Todas as telas do M0 em pt_BR; `TranslationKeysTest` verde; páginas 404/419/429/500 em português, sem stack trace com `APP_DEBUG=false`. |
| C15 | CI | Push na `main` roda `test` e `build`; `public/build` é commitado pelo Actions com `build: compile assets`; o commit do Actions não dispara novo build. |
| C16 | Deploy | `bash deploy/update.sh <tag>` no Hostinger (ou simulação no Docker `hostinger-dev`) termina sem erro; `/up` responde 200; cron configurado. |
| C17 | ADR-0012 respeitado | Não existem os valores `admin`/`manager`/`operator` no enum nem regra por perfil em policies (`grep` em `app/`). |
| C18 | Comandos | `ehda:create-admin` e `ehda:create-company` funcionam conforme 5.5 e geram auditoria. |

---

## 11. Perguntas em aberto

| # | Pergunta | Para quem |
|---|---|---|
| P1 | Em que módulo entra o CRUD web de empresas pelo admin da plataforma? (M0 entrega só CLI + lista somente leitura.) _Status 02/01/2027: CRUD existe em `Admin/CompanyController`._ | Jef |
| P2 | Confirmar o role provisório `member` até o ADR-0012 ser aceito, e qual role o primeiro usuário de cada empresa recebe na migração. | Jef |
| P3 | Domínio de produção (ADR-0014: "a definir", ex.: `ehda.uailabs.net`) — necessário para `.env`, `MAIL_FROM_ADDRESS` e scripts de deploy. _Status 02/01/2027: produção em `ehda.uailabs.net`._ | Jef |
| P4 | Empresa precisa de "suspensa/ativa" já no M0? Não está na SPEC; hoje só existe `users.active`. | Jef |
| P5 | Duração do "Manter conectado" (padrão do Laravel é longa). Proposta: limitar a 30 dias. | Jef / `seguranca` |
| P6 | Confirmar banco em UTC com exibição no fuso da empresa (D7). Se preferirem `America/Sao_Paulo` como no PP, registrar em ADR. | Jef |
| P7 | Aprovar a obtenção das fontes Inter 500/600 e Space Grotesk 500/600/700 (woff2, OFL) via `npm pack @fontsource/...` sem adicionar dependência. | Jef |
| P8 | Confirmar que o EHDA deve aceitar CNPJ alfanumérico (recomendado). | Jef |
| P9 | 2FA para o admin da plataforma: pós-MVP como no PP (SR-17)? | Jef / `seguranca` |
| P10 | `docs/modelo-de-dados.md` ainda usa nomes em português e tabela `ROLE` (`role_id`); a SPEC usa `role` string. Atualizar o modelo de dados para a SPEC? | Jef |
| P11 | Busca global e notificações da barra superior: confirmar que ficam para o M6. _Status 02/01/2027: existem (`GlobalSearchController`, `NotificationsController`)._ | Jef |
| P12 | Quem lê `audit_logs` e quando: admin da plataforma (M8) e/ou admin da empresa (M6, depende do ADR-0012)? Retenção do IP (LGPD; PP anonimiza após 90 dias). | Jef / `seguranca` |

### Respostas do diretor de TI (27/11/2026)

Padrões adotados para destravar o M0. Jef pode revisar qualquer item; mudanças viram ADR.

| # | Resposta |
|---|---|
| P1 | CRUD web de empresas pelo admin da plataforma entra no **M6**. No M0: comandos CLI + lista somente leitura. |
| P2 | Aprovado `member` provisório. O primeiro usuário de cada empresa nasce `member`; a migração para os perfis do ADR-0012 é planejada quando ele for aceito. |
| P3 | **Aberta — decisão do Jef** (domínio de produção). Até lá, usar `ehda.test` no local e placeholders no `.env.example`. |
| P4 | Sim: `companies.status` (`active`, `suspended`) já no M0. Usuário de empresa suspensa não entra (mesma mensagem genérica) e o evento é auditado. |
| P5 | "Manter conectado" limitado a **30 dias**. |
| P6 | Aprovado: banco em **UTC**, exibição no fuso da empresa (`settings.timezone`, padrão `America/Sao_Paulo`). |
| P7 | Aprovado: fontes Inter e Space Grotesk (woff2, OFL) obtidas via `npm pack @fontsource/...`, versionadas em `public/fonts`, sem dependência no `package.json`; arquivo de licença junto. |
| P8 | Aprovado: CNPJ alfanumérico aceito. |
| P9 | 2FA do admin da plataforma: pós-MVP, registrado como risco aceito até o M8. |
| P10 | Sim: `docs/modelo-de-dados.md` passa a seguir a SPEC (nomes em inglês, `role` string). Atualizado pelo diretor. |
| P11 | Busca global e notificações ficam para o **M6**; no M0 os ícones não aparecem (D9). |
| P12 | `audit_logs`: leitura pelo admin da plataforma (M8) e pelo admin da empresa (M6, depende do ADR-0012). IP anonimizado após **90 dias** por job agendado, como no PP. |

### Atualização após decisões de 27/11/2026 (diretor de TI)

O ADR-0012 foi **aceito** (perfis criados pela empresa, permissões por módulo com Ver/Criar/Editar/Excluir/Exportar, ajuste individual permitir/negar, só o Admin gerencia). Isso muda o plano:

- **B1 e B2 resolvidos.** Sai o enum provisório `platform_admin`/`member` (D1 e P2 deste plano ficam substituídos). Entra: `users.is_platform_admin` (bool) + `users.role_id`; tabelas `roles`, `role_permissions`, `user_permission_overrides`.
- **Motor de permissões no M0:** enums `Module` e `PermissionAction`; serviço de permissão efetiva (ajuste individual → perfil; Admin do sistema = tudo; "Ver" implícito em qualquer ação), cacheado por requisição; Gate/`before` e helper para policies; diretiva Blade para menu (`@canModule`). Ordem de checagem: empresa (404) antes de permissão (403).
- **Perfis padrão:** criação de empresa (`ehda:create-company` e seed) gera Admin (sistema), Gestor e Operador; o primeiro usuário recebe Admin. Regras protegidas: Admin do sistema não editável nem excluível; último Admin ativo não pode ser removido, desativado ou rebaixado.
- **Telas de gestão** (perfis, usuários, ajustes individuais) ficam no **M6**; o M0 entrega o motor, os seeds e os testes.
- **Testes novos obrigatórios:** `PermissionResolverTest` (perfil, permitir, negar, Ver implícito, Admin do sistema), `LastAdminProtectionTest`, `RoleIsolationTest` (perfil de outra empresa → 404), `MenuVisibilityTest` (módulo sem Ver não aparece) e auditoria das mudanças de permissão.
- **C17 substituído:** "Perfis padrão criados por empresa; permissão efetiva conforme ADR-0012; nenhuma checagem de permissão só no front (grep por `@can`/policies nas rotas)."

---

## Implementação (27/11/2026, agentes `dev-backend` + `dev-frontend`)

Situação: **implementado; achados de `qa` ([M00-qa.md](M00-qa.md)), `seguranca` ([M00-seguranca.md](M00-seguranca.md)) e `revisor` ([M00-revisao.md](M00-revisao.md)) corrigidos; falta o revisor conferir o diff de M-01/M-02** (ADR-0015). Commits locais no repositório de rascunho (sem push).

### O que foi feito

| Área | Entrega |
|---|---|
| Esqueleto | Laravel 13 (lock do Photo Party: `laravel/framework` 13.42.0) na raiz do repositório, convivendo com `docs/`, `design/`, `SPEC.md`, `CLAUDE.md`. Pest 4, Pint, Vite 8, Tailwind 3, `@alpinejs/csp`, Vitest. Sem pacote fora da lista do plano/PP. |
| Banco | `companies` (com `status`, P4), `roles` + `role_permissions`, `users` (`is_platform_admin`, `role_id`) + `user_permission_overrides` + `password_reset_tokens` + `sessions`, `cache`, `jobs`, `audit_logs`. Todas reversíveis. |
| Isolamento | `BelongsToCompany` (escopo `company`, nega ao admin da plataforma — D4; `forCompany()` — D5), `HasPublicUuid`, `CompanyScopedPolicy` (404 entre empresas antes de 403 por permissão), `CompanyPolicy`, `RolePolicy`. |
| Permissões (ADR-0012) | Enums `Module`, `PermissionAction`, `PermissionEffect`; `PermissionResolver` (scoped, cache por requisição); `PermissionManager` (único ponto de escrita, transação + auditoria antes/depois); `DefaultRoles` (Admin do sistema, Gestor, Operador); Gates `{módulo}.{ação}` e `manage-company`; diretiva `@canModule`; menu filtrado por "Ver". Proteções nos models: Admin do sistema somente leitura e único por empresa; perfil com usuários não é excluído; último Admin ativo não pode ser desativado, rebaixado nem excluído. |
| Auth | Login com "Manter conectado" (30 dias, P5), logout POST, esqueci/redefinir senha (Form Requests, fila, derruba sessões), throttle e-mail+IP e por IP, timebox 600 ms, mensagem única para senha errada/inativo/empresa suspensa, `last_login_at`, `EnsureUserIsActive`. |
| Segurança | `SecurityHeaders` (CSP `self` sem `unsafe-*`, HSTS, DENY, nosniff, Referrer/Permissions-Policy, COOP), `ProductionHardening`, canal de log `security`, `.htaccess` do PP, `robots.txt` `Disallow: /`, páginas de erro 401/403/404/419/429/500/503 em pt_BR sem estilo inline. |
| Auditoria | `audit_logs` + `AuditLogger`; ações `auth.*`, `platform.*`, `permissions.*`, `users.*`; `ehda:anonymize-audit-ips` diário (P12, 90 dias). |
| Comandos | `ehda:create-admin`, `ehda:create-company` (perfis padrão + primeiro usuário Admin + link de senha pela fila), `ehda:anonymize-audit-ips`. |
| Front | Layouts `base`, `guest` (login dividido), `shell` (casca comum), `app`, `admin`; `nav/{sidebar,topbar,mobile-bar,bottom-nav,drawer,item}`; `icon`, `logo`, `page-header`, `button`, `label`, `input-error`, `password-input`, `flash`, `confirm-form`. Telas: login, esqueci/redefinir senha, dashboard (data no fuso da empresa + estado vazio), admin (lista paginada de empresas que vira cards no celular). Alpine CSP: `navDrawer`, `userMenu`, `passwordToggle`, `confirmSubmit`. Fontes Inter 400–700 e Space Grotesk 500–700 em `public/fonts` com licenças OFL (P7). |
| Seeds | Empresas A (Alvorada) e B (Boa Vista), perfis padrão, `a1` Admin, `a2` Operador, `inativo` Operador (inativo), `b1` Admin, `b2` Gestor, `admin@ehda.test`. Idempotente; aborta em produção e sem `SEED_PASSWORD`. |
| CI e deploy | `.github/workflows/build.yml` (Pint, testes, Vitest, `composer audit --locked`, `npm audit --audit-level=high`, commit de `public/build`, concorrência); `deploy/install.sh` e `deploy/update.sh` (por tag — D13). |

### Desvios do plano (com motivo)

| # | Desvio | Motivo |
|---|---|---|
| X1 | Ordem das migrations: `companies` 000000, `roles` 000001, `users` 000002, `cache` 000003, `jobs` 000004. | `users.role_id` tem FK para `roles`, criada antes. |
| X2 | `roles.company_id` com `cascadeOnDelete`; `users.role_id` com `restrictOnDelete`. | Perfis morrem com a empresa (que já é protegida por D3); perfil em uso não some. |
| X3 | `role_permissions` e `user_permission_overrides` sem `company_id`/`uuid` (como na SPEC 4); models `RolePermission` e `UserPermissionOverride` na allowlist do teste de arquitetura. | Filhas de `Role`/`User`, nunca em URL, só lidas pelo pai já isolado e escritas só pelo `PermissionManager`. |
| X4 | "Ver" implícito calculado no `PermissionResolver` e gravado pelo `PermissionManager::normalize()`; **"Negar" explícito no Ver fecha o módulo inteiro**. | ADR-0012 diz que qualquer ação liga o Ver; sem regra para "Negar Ver" + "Permitir Criar". Interpretado como: negar Ver esconde o módulo (sem Ver nada funciona). Confirmar no M6. |
| X5 | `BelongsToCompany`: usuário autenticado **sem** empresa (admin da plataforma) pode criar registro de empresa **se** informar `company_id` explicitamente; sem ele, `LogicException`. | O CRUD de empresas do M6 cria os perfis padrão logado como admin da plataforma. Leitura continua negada (D4). |
| X6 | Cores numa fonte única `resources/design/tokens.json`, lida pelo `tailwind.config.js` e por `App\Support\DesignTokens` (`theme-color`). Tokens extras: `on-dark`, `line.strong`, `neutral`, `surface`. | C13 ("trocar em um lugar") vale também para o `theme-color`, que não passa pelo CSS; cores do protótipo sem nome no plano (texto sobre o painel escuro, borda de campo, contador cinza). |
| X7 | Componente `layouts/shell` compartilhado por `app` e `admin`. | Mesma casca nas duas áreas sem duplicar marcação. |
| X8 | Botão "conta" da barra móvel abre a gaveta (que tem usuário, empresa e "Sair"). | O protótipo não define o que ele abre; a gaveta já tem tudo e evita um segundo menu. |
| X9 | Form Requests em `App\Http\Requests\Auth\`; derrubar sessões num serviço `SessionTerminator`. | Organização; o teste de arquitetura proíbe a facade `DB` em controllers. |
| X10 | Empresa suspensa (P4): login recusado com `auth.failed` e `auth.login_failed` com `reason`; sessão aberta encerrada pelo `EnsureUserIsActive`; `PermissionResolver` também nega. | Resposta P4. |
| X11 | Alias `platform-admin` registrado no `AppServiceProvider` (como o `admin` do PP), não em `bootstrap/app.php`. | Mantém o módulo admin isolado, igual ao PP. |
| X12 | Pacotes Symfony atualizados (`http-kernel`, `mailer`, `routing` etc., 7.4.24/25) em relação ao lock do PP. | `composer audit` acusou 5 CVEs de 25/11/2026 no lock do PP. **O PP precisa da mesma atualização.** |
| X13 | `Model::shouldBeStrict()` fora de produção: atribuição em massa de campo protegido lança `MassAssignmentException` (os testes de "never mass assigns" conferem a exceção). | Comportamento pedido em 3.2; deixa o erro visível cedo. |
| X14 | Teste de CSRF usa `PreventRequestForgery` (nome do middleware no Laravel 13) e também confere `Sec-Fetch-Site: cross-site`. | Laravel 13 trocou o `VerifyCsrfToken`. |
| X15 | `public/build` não foi commitado localmente; `.gitignore` igual ao do PP (o Actions commita o build). | Mesmo modelo do PP (ADR-0014). |
| X16 | Testes além da lista do plano (empresa suspensa, cookie de 30 dias, fuso do dashboard, CSP sem inline, sem recurso externo, anonimização de IP, cache do resolver, Gates, `@canModule`). | Cobrir as respostas do diretor e o motor do ADR-0012. |

### Como rodar (local)

```bash
cp .env.example .env            # ajustar DB_* (MySQL do hostinger-dev) ou usar SQLite
composer install && npm ci
php artisan key:generate
php artisan migrate:fresh --seed  # precisa de SEED_PASSWORD no .env
npm run build                     # ou npm run dev
php artisan serve                 # ou vhost ehda.test
php artisan test && npx vitest run && vendor/bin/pint --test
```

Usuários do seed (senha = `SEED_PASSWORD`): `a1@empresa-a.test` (Admin), `a2@empresa-a.test` (Operador), `b1@empresa-b.test` (Admin), `b2@empresa-b.test` (Gestor), `inativo@empresa-a.test` (bloqueado), `admin@ehda.test` (plataforma).

### Resultado da verificação nesta sessão

- `php artisan test`: **292 testes, 3144 asserções, verde, nenhum `skip`** (SQLite em memória; inclui os testes do `qa` e do `seguranca`). `npx vitest run`: 7 testes, verde. (Primeira entrega: 202 testes.)
- `vendor/bin/pint --test`: limpo. `composer audit`: sem advisories. `npm audit --audit-level=high`: 0 vulnerabilidades.
- `npm run build`: ok. `php artisan migrate:fresh --seed`, `migrate:rollback --step=99` e `migrate` em SQLite: ok; `db:seed` de novo não duplica. `config:cache`/`route:cache`/`view:cache`: ok.
- `ehda:create-company` real em SQLite: cria empresa (CNPJ alfanumérico), 3 perfis, usuário Admin, auditoria e job do e-mail na tabela `jobs`; `queue:work` processa e o link sai no log.
- Chrome headless (Playwright) com `php artisan serve`: login, dashboard, admin e 404 em **390, 768 e 1440 px** sem rolagem horizontal, sem elemento cortado, alvos ≥ 44 px abaixo de 1024 px, nenhum texto a menos de 16 px da borda, nenhuma requisição externa, nenhuma violação de CSP no console; gaveta abre com foco no "Fechar", fecha no Esc e devolve o foco; logout pela gaveta e pelo menu da conta.
- C13: trocar `brand.600` em `tokens.json` muda o CSS gerado; revertido.

### Pendências de verificação (fora do alcance desta sessão)

| Item | Onde verificar |
|---|---|
| C4 em **MySQL/MariaDB**: `migrate:fresh` → `rollback --step=99` → `migrate`; FKs `restrictOnDelete`; `lockForUpdate` do `PermissionManager`; colunas JSON; collation do `unique(email)`. | Docker `hostinger-dev` |
| C9 com Apache: headers também nos estáticos (`.htaccess`) e ausência de `X-Powered-By` com `expose_php=On`. | `curl -sI http://ehda.test/login` e um `.css` de `public/build` |
| C15: workflow no GitHub (permissão `contents: write`, commit `build: compile assets` sem laço). | Primeiro push na `main` |
| C16: `deploy/install.sh` e `deploy/update.sh <tag>` no Hostinger, `/up` 200, cron. A tag precisa apontar para um commit que já tenha o `public/build` do Actions. **Domínio (P3) ainda aberto**: scripts usam `DOMAIN=ehda.uailabs.net` como placeholder sobrescrevível por variável. | Hostinger / simulação no `hostinger-dev` |
| SMTP do Hostinger e `MAIL_FROM_ADDRESS` (depende de P3). | Produção |
| Tempo real do timebox (600 ms) contra o bcrypt do servidor. | Hostinger |
| Revisão do `revisor` (ADR-0015); confirmar a interpretação X4 no plano do M6. | Próximo passo do fluxo |
| `deploy/update.sh` com falha simulada (SEC-11): conferir que o site fica em manutenção. | `hostinger-dev` |

### Correções da revisão de QA e segurança (27/11/2026)

Os testes dos revisores (`tests/Feature/QA/`, `tests/Feature/Security/M00SecurityReviewTest.php`) ficaram sem `skip` e viraram regressão; nenhum foi enfraquecido.

| Achado | Correção | Testes |
|---|---|---|
| QA-01 / SEC-01 (média) | `PasswordResetController@update` devolve sempre `passwords.token` para qualquer falha (e-mail inexistente, token inválido/vencido); o motivo real vai para o canal `security` sem e-mail. O broker já aplica o mesmo timebox (`auth.timebox_duration`) nos dois casos. | `AuthQaTest`, `SEC-01`, `PasswordResetTest` (timebox do broker) |
| SEC-02 | Coluna `users.remember_issued_at`; cada login com "Manter conectado" troca o `remember_token` e grava a data; middleware `EnforceRememberLifetime` (grupo `web`) encerra a sessão quando o login veio do cookie e o token não tem data ou tem mais de `ehda.remember_days` (30). Auditoria `auth.remember_expired`. | `SEC-02`, `LoginTest` (29 dias ok, token sem data recusado) |
| SEC-03 | `BelongsToCompany` nega tudo sem usuário autenticado (fail closed), também no console. `forCompany()` troca o escopo global por filtro explícito: é o caminho de jobs, comandos e URLs assinadas. Teste do dev ajustado ("denies everything without an authenticated user…"). | `SEC-03`, `CompanyIsolationTest` |
| SEC-04 | `PermissionManager` confere a empresa do ator (usuário autenticado) contra a do usuário/perfil/empresa alvo em todos os métodos; senão `CrossCompanyException`, renderizada como 404. Sem ator (comandos, seeds) é código de sistema. Admin da plataforma não usa o serviço. Nova `UserPolicy` (404 entre empresas, 403 sem perfil Admin) e `User::resolveRouteBinding()` só dentro da empresa de quem está logado. Lógica "só o Admin gerencia" compartilhada com a `RolePolicy` (`Policies\Concerns\ManagedByCompanyAdmin`). | `SEC-04`, `UserIsolationTest` |
| QA-03 | `isCompanyAdmin()` exige perfil da mesma empresa; `manage-company` usa isso + `canSignIn()`. | `TenancyRoutesQaTest` |
| SEC-05 | CI com `permissions: contents: read` no topo, `contents: write` só no job `build`; `persist-credentials: false` no job `test`; ações fixadas por SHA (checkout v4.4.0, setup-node v4.4.0, setup-php 2.40.0). Também corrigido o `if:` do job `build`, que era YAML inválido (dois-pontos + espaço em escalar simples) — **o mesmo erro existe no workflow do Photo Party**. | validação YAML local |
| SEC-06 | `ehda:create-admin` valida com `Password::defaults()` + mínimo 12; ao trocar a senha de admin existente, zera o `remember_token` e derruba as sessões. | `CreateAdminTest` |
| QA-02 | `LoginController` só usa a URL pedida antes do login se for da área do usuário (`/admin` para a plataforma, fora de `/admin` para empresa) e do próprio host; usa só caminho + query. | `AuthQaTest`, `LoginTest` |
| QA-04 | Coluna `roles.system_key` (`admin`, `manager`, `operator`), única por empresa, fora do `$fillable` e imutável; `DefaultRoles::ensureFor()`/`find()`, seed, factory e helpers de teste usam a chave, não o nome. Nome padrão já usado por perfil próprio recebe sufixo. | `AuditAndSeedQaTest`, `LastAdminProtectionTest` |
| QA-05 | Topo do desktop: nome da empresa e do usuário quebram linha (sem corte, sem perder informação); `/admin`: CNPJ e data com `whitespace-nowrap`, selo com largura do conteúdo no card do celular. Conferido no Chrome em 390/768/1440 com nome de empresa de 114 caracteres e nome de usuário longo: sem rolagem horizontal, nada cortado, alvos ≥ 44 px. | `NavigationTest` (2 novos) |
| SEC-08 | Views `errors/405`, `errors/4xx` e `errors/5xx` em pt-BR sobre `errors.minimal`. | `ProductionHardeningTest` (405, 410, 502, `DELETE /login`) |
| SEC-11 | `update.sh` sem `trap … up`: em erro o site fica em manutenção e o script explica o que fazer; `artisan up` só no fim do caminho de sucesso. | sintaxe (`bash -n`); simulação pendente |
| SEC-12 | `.env.example` com `SEED_PASSWORD=` vazio e nota de `LOG_LEVEL=warning` em produção; seeder só roda em `local`/`testing` e, sem `SEED_PASSWORD`, gera senha aleatória e mostra uma vez no console. | `DatabaseSeederTest` |
| SEC-14 | `SessionTerminator` registra aviso no canal `security` quando o driver não é `database`; `ProductionHardening` registra `critical` no boot de produção nesse caso. | `ProductionHardeningTest` |

Desvio novo: X17 — as migrations base de `users` (`remember_issued_at`) e `roles` (`system_key`) foram editadas em vez de criar migrations novas, porque nada foi implantado ainda; a partir do primeiro deploy, toda mudança vira migration nova.

Para o Photo Party (mesmos problemas, fora do escopo do EHDA): SEC-01, SEC-02 (pior: sem limite no guard), SEC-03, SEC-05, SEC-06 e o `if:` YAML inválido no workflow.

### Riscos aceitos e backlog

| Achado | Resumo | Decisão | Módulo previsto |
|---|---|---|---|
| SEC-07 | `email_hash` em SHA-256 sem chave (reversível por dicionário) | Avaliar troca por HMAC com chave dedicada (cuidado com a rotação da `APP_KEY`) | Avaliar no M8 |
| SEC-09 | `audit_logs` append-only só por convenção | Bloquear `update`/`delete` no model (exceto anonimização de IP) e avaliar encadeamento de hash | M8 |
| SEC-10 | Sem alerta ativo de eventos de segurança | Resumo agendado do canal `security` por e-mail (SMTP do Hostinger) | M8 |
| S-07 (revisão) | Rota fora de `auth` que faça binding de model com `BelongsToCompany` precisa de URL assinada que confira a empresa codificada na assinatura | Teste de arquitetura + caminho único de URL assinada (usar `forCompany()` só sem usuário) | M1 |
| S-02 (revisão) | "Manter conectado" vale para um aparelho por vez (o token é trocado a cada login com a opção marcada) | Aceito (mais seguro); explicar na ajuda; se incomodar, token por aparelho em tabela própria | M6 |
| SEC-13 | Admin da plataforma pode gravar registro de qualquer empresa informando `company_id` (X5) | Restringir a um caminho explícito e auditado ao criar o CRUD de empresas | M6 |
| P9 | 2FA do admin da plataforma | Risco aceito até o M8 (resposta do diretor) | M8 |

### Correções da revisão final (M00-revisao.md)

| Item | Correção | Testes |
|---|---|---|
| M-01 (obrigatório) | `BelongsToCompany::forCompany()` só troca o escopo global quando **não** há usuário autenticado (jobs, comandos, URLs assinadas). Com usuário logado o escopo continua e o filtro é somado: logado na empresa A, `forCompany(B)` devolve vazio (fail closed, escolhido em vez de exceção); admin da plataforma também recebe vazio. Comentário enganoso do teste corrigido. | `CompanyIsolationTest`: "never widens access with forCompany() while authenticated" (`Probe` e `Role` → 0 para B; A → só A) e, sem login, `forCompany(B)` → só registros da B (`Probe` e `Role`) |
| M-02 (obrigatório) | `deploy/update.sh` com `set -Eeuo pipefail`: o trap `ERR` também dispara em falhas dentro de funções (`composer_run`); o site continua em manutenção e a mensagem de ajuda aparece. | `bash -n` + simulação local de `set -E` com falha dentro de função; simulação completa no `hostinger-dev` continua pendente |
| S-01 | `User::canManageCompany()` (Admin do sistema da própria empresa + `canSignIn()`), usado pelo Gate `manage-company` e por `ManagedByCompanyAdmin` (Role/UserPolicy). | suíte existente |
| S-03 | `ehda:create-admin` audita `platform.admin_password_changed` quando só troca a senha de admin existente (`platform.admin_created` só na criação). | `CreateAdminTest` |
| S-04 | `ProductionHardening` registra cada aviso `critical` (driver de sessão, `APP_DEBUG`) uma vez por processo PHP, não a cada requisição. | `ProductionHardeningTest` |
| S-02 | Registrado: **"Manter conectado" vale para um aparelho por vez** — marcar a opção num aparelho troca o token e encerra o "lembrar" do outro (a sessão aberta continua até expirar). Ver tabela de riscos/backlog (M6). | — |
| S-07 | Teste de arquitetura "rota sem login exige URL assinada" anotado para o M1 na tabela de riscos/backlog. | — |

Não feitos nesta rodada (não pedidos pelo diretor): S-05 (helper `Role::ofCompany()`) e S-06 (ordem das chaves de erro em `lang/pt_BR/app.php`). S-08: link para os relatórios no cabeçalho desta seção.

## Aceite do diretor de TI (27/11/2026)

**Status: Aceito.** Fluxo do ADR-0015 cumprido: plano (arquiteto) → implementação (dev) → QA (`M00-qa.md`) e segurança (`M00-seguranca.md`) em paralelo → correções → revisão (`M00-revisao.md`) → correções M-01/M-02 → aceite.

- Verificado pelo diretor: `php artisan test` 292 testes verdes, nenhum `skip` de QA/SEC restante, Pint limpo; isolamento `forCompany()` conferido no código e nos testes.
- Pendências que dependem do ambiente do Jef (não bloqueiam o M1): C4 em MySQL (`hostinger-dev`), headers via Apache, C15 no GitHub Actions, C16 deploy no Hostinger (domínio P3), SMTP real, falha simulada do `update.sh`.
- Riscos aceitos: ver a tabela "Riscos aceitos e backlog" acima.
