# M00 — Fundação · Relatório de QA

- **Agente:** `qa` (ADR-0015) · **Data:** 2026-11-27 · **Objeto:** implementação do M0 descrita em `M00-fundacao.md` (seções 10, "Respostas do diretor de TI", "Atualização após decisões de 27/11/2026" e "Implementação").
- **Ambiente:** PHP 8.3.6, SQLite (arquivo e memória), Node + Vite, Chrome headless (`/usr/bin/google-chrome`) com Playwright para Python, `php artisan serve` com `APP_DEBUG=false`. Sem MySQL, sem Apache, sem GitHub Actions, sem Hostinger.
- **Resultado geral:** M0 **aprovado com ressalvas**. Nenhum achado de severidade alta. 1 média, 4 baixas. Nenhum critério de aceite falhou; 3 não são verificáveis aqui (C4 parcial, C15, C16).

## 1. Comandos executados

| Comando | Resultado |
|---|---|
| `php artisan test` (suíte do dev) | 202 testes, verde |
| `php artisan test` (com os testes do QA) | 244 passam + 5 pulados do QA (`skip('BUG QA-NN')`). Os 4 `skip('SEC-NN')` e os 3 testes OK em `tests/Feature/Security/M00SecurityReviewTest.php` são do agente `seguranca`, não fazem parte deste relatório |
| `npx vitest run` | 7 testes, verde |
| `vendor/bin/pint --test` | limpo (inclui `tests/Feature/QA`) |
| `php artisan migrate:fresh --seed` (SQLite, base separada `/tmp/qa-m0/qa.sqlite`) | ok: 2 empresas, 6 perfis, 132 permissões, 5 usuários de empresa (1 inativo) e 1 admin da plataforma |
| `php artisan db:seed` de novo | mesmos números (não duplica) |
| `php artisan migrate:rollback --step=99` + `migrate` (SQLite) | ok |
| `APP_ENV=production php artisan db:seed --force` | aborta com "O seeder de demonstração não roda em produção…" |
| `npm run build` | ok |
| `npm audit --audit-level=high` · `composer audit --locked` | 0 vulnerabilidades · sem advisories |
| `curl -sI /login` (servidor embutido do PHP) | CSP sem `unsafe-*`, HSTS, `DENY`, `nosniff`, Referrer-Policy, Permissions-Policy, COOP; sem `X-Powered-By` |
| `curl /up` · `/robots.txt` | 200 · `Disallow: /` |

## 2. Critérios de aceite

| # | Situação | Evidência / observação |
|---|---|---|
| C1 | **Passou** | Pest e Vitest verdes (acima). |
| C2 | **Passou** | Pint limpo. |
| C3 | **Passou** (local) | `npm audit` e `composer audit` limpos nesta sessão; no CI não foi verificado (ver C15). |
| C4 | **Parcial / não verificável** | Rollback e migrate em SQLite ok. Em **MySQL/MariaDB** não há banco nesta sessão: ficam sem verificação FKs `restrictOnDelete`, `lockForUpdate` do `PermissionManager`, JSON e collation do `unique(email)`. Verificar no Docker `hostinger-dev`. |
| C5 | **Passou** | Números conferidos acima; teste novo prova que rodar de novo não reativa o inativo, não duplica permissões nem sobrescreve perfil editado (ver ressalva QA-04). |
| C6 | **Passou** | A → `/dashboard`, admin → `/admin`; inativo e empresa suspensa recebem "E-mail ou senha incorretos."; 6ª tentativa → "Muitas tentativas…". Testado também com variações de caixa/espaços no e-mail (mesmo contador). Ressalva QA-02 (redirecionamento "intended"). |
| C7 | **Passou** | Varredura de **todas** as rotas GET do app logado como Admin da empresa A: nenhuma mostra nome, CNPJ ou UUID da B. Admin da plataforma → 404 em `/dashboard` e em todas as rotas de recurso; Admin da empresa → 404 em `/admin`. |
| C8 | **Passou com ressalva** | "Esqueci minha senha" dá a mesma mensagem para e-mail existente, inexistente e pedido repetido em 60 s; e-mail vai para a fila; link redefine, é de uso único e derruba sessões. **Mas** o formulário de *redefinição* revela se o e-mail existe (QA-01). |
| C9 | **Passou** (sem Apache) | Headers conferidos no servidor do PHP e pelos testes. Headers em estáticos via `.htaccess` e `expose_php=On` no Apache: não verificável aqui. |
| C10 | **Passou** | Teste novo percorre login certo/errado/e-mail inexistente, logout, reset, mudanças de permissão, ativação e `ehda:create-admin`: nenhuma linha de `audit_logs` contém senha, token, hash da senha ou e-mail em claro; `company_id` correto por empresa. |
| C11 | **Passou** (ressalvas baixas QA-05) | Login, esqueci a senha, login com erro, dashboard (Admin A e Gestor B), gaveta aberta, admin e 404 (convidado e logado) em 390/768/1440: sem rolagem horizontal, nada cortado, nenhum texto a < 16 px da borda, todos os alvos ≥ 44 px abaixo de 1024, menu lateral só ≥ 1024, barra + nav inferior + gaveta abaixo. Repetido com nome de empresa (107 caracteres) e de usuário longos. Screenshots em `/tmp/qa-m0/`. |
| C12 | **Passou** | Nenhuma requisição fora de `127.0.0.1:8123` em nenhuma página; console sem violação de CSP (só o 404 da própria página de erro). |
| C13 | **Passou** | Trocar `brand.600`/`DEFAULT` em `resources/design/tokens.json` muda as 6 ocorrências no CSS gerado (`31 79 209` → `0 166 81`); revertido e rebuild feito. |
| C14 | **Passou** | Telas em pt_BR; 404 conferida no navegador com `APP_DEBUG=false` (sem stack trace); 401/403/419/429/500/503 cobertas pelos testes do dev. |
| C15 | **Não verificável** | Exige push na `main` e GitHub Actions. |
| C16 | **Não verificável** | Exige Hostinger (ou o Docker `hostinger-dev`) e domínio (P3 aberta). |
| C17 (substituído) | **Passou** (ressalva QA-03) | Perfis padrão por empresa; permissão efetiva conforme ADR-0012 (perfil, permitir, negar, Ver implícito, Admin do sistema, "Negar Ver" fecha o módulo — X4); menu só filtra a apresentação, a checagem real está em Gate/policy. |
| C18 | **Passou** | Testes do dev cobrem `ehda:create-admin` e `ehda:create-company` com auditoria; auditoria do `create-admin` revalidada no teste de dados sensíveis. |

## 3. Achados

| ID | Severidade | Resumo |
|---|---|---|
| QA-01 | **Média** | Formulário de redefinição de senha revela se o e-mail existe |
| QA-02 | Baixa | Depois do login, `intended` pode levar à área errada (404) |
| QA-03 | Baixa | `isCompanyAdmin()` não confere se o perfil é da mesma empresa |
| QA-04 | Baixa | Seed cria perfil padrão duplicado se Gestor/Operador for renomeado |
| QA-05 | Baixa | Ajustes visuais: nome da empresa cortado no topo desktop, CNPJ quebrado no meio, selo "Ativa" esticado |

### QA-01 — Redefinição de senha permite enumerar e-mails (média)

Mesmo achado que o `SEC-01` do agente `seguranca` (registrado nos dois relatórios de propósito).

1. `POST /reset-password` com `token` qualquer (ex.: 64 × `a`), senha válida e `email` de um usuário existente → erro "Este link de redefinição de senha é inválido ou expirou." (`passwords.token`).
2. Mesmo pedido com e-mail inexistente → "Se o e-mail estiver cadastrado, enviaremos um link…" (`passwords.user`).
3. As mensagens diferentes dizem se o e-mail existe. A tela "Esqueci minha senha" foi feita para não revelar isso (C8, SPEC 7). O throttle (5/min por IP) só deixa mais lento.

Sugestão: em `PasswordResetController@update`, devolver a mesma mensagem (`passwords.token`) para `INVALID_USER` e `INVALID_TOKEN`. Teste: `tests/Feature/QA/AuthQaTest.php` → "does not reveal on the reset form whether the e-mail exists" (`skip('BUG QA-01')`).

### QA-02 — Redirecionamento "intended" leva à área errada (baixa)

1. Sem login, abrir `/dashboard` → vai para `/login` e guarda `/dashboard` como destino.
2. Entrar como `admin@ehda.test` → vai para `/dashboard` → **404**. O caso contrário também acontece: usuário de empresa que abriu `/admin` antes cai em 404.

Não vaza dado (as duas áreas respondem 404), mas o primeiro acesso parece quebrado. Sugestão: em `LoginController@store`, ignorar o `intended` quando ele não pertence à área do usuário (ou usar `intended` só se a URL começar com a área de `homeRoute()`). Testes: `AuthQaTest.php`, dois testes com `skip('BUG QA-02')`.

### QA-03 — `User::isCompanyAdmin()` não confere a empresa do perfil (baixa, defesa em profundidade)

1. Usuário da empresa A com `role_id` apontando para o perfil Admin da empresa B, gravado direto no banco (o model impede isso; o caminho é banco corrompido, importação ou SQL manual).
2. `PermissionResolver` nega tudo (correto: confere `role.company_id`), mas `isCompanyAdmin()` devolve `true` e o Gate `manage-company` libera. `RolePolicy` também usa `isCompanyAdmin()`, então ele gerenciaria perfis da **própria** empresa A.

Os dois caminhos deveriam concordar. Sugestão: `isCompanyAdmin()` exigir `role->company_id === company_id` (como o resolver). Teste: `TenancyRoutesQaTest.php` → "grants nothing when role_id points to a role of another company" (`skip('BUG QA-03')`).

### QA-04 — Perfil padrão duplicado depois de renomear (baixa)

1. `php artisan db:seed`.
2. Renomear o Operador da empresa A para "Operador de campo" (`PermissionManager::updateRole`).
3. `php artisan db:seed` de novo → a empresa A passa a ter 4 perfis (novo "Operador"), e `a2`/`inativo` são movidos para ele.

Causa: `DefaultRoles::ensureFor()` reconhece Gestor/Operador pelo **nome traduzido**. Hoje só o seed local roda `ensureFor` em empresa existente, por isso a severidade baixa. Quando o M6 deixar renomear perfis, qualquer outra chamada de `ensureFor` vai criar duplicatas. Sugestão: marcar os perfis padrão com uma chave estável (ex.: coluna `preset`) ou rodar `ensureFor` só na criação da empresa. Teste: `AuditAndSeedQaTest.php` → "does not create a duplicated default role when a default role was renamed" (`skip('BUG QA-04')`).

### QA-05 — Ajustes visuais (baixa, sem perda de função)

Comparado com `design/canvas/Login.dc.html` e `Main.dc.html`; a estrutura bate (login dividido, menu lateral, topo, gaveta).

1. **Nome da empresa cortado no topo desktop (1440):** com nome longo (107 caracteres) a barra superior corta com "…" e **sem `title`**, então o nome inteiro não aparece em lugar nenhum no desktop (no celular aparece inteiro). Isso vai contra o ADR-0009 ("sem perda de informação"). No mesmo caso o nome do usuário quebra em duas linhas centralizadas, e o perfil ("Admin") fica alinhado à esquerda. Screenshot: `long-dashboard-1440.png`.
2. **CNPJ quebrado no meio** na tabela de `/admin` em 768 px ("11.222.333/0001-" / "81"). Sugestão: `whitespace-nowrap` na célula. Screenshot: `admin-768.png`.
3. **Selo "Ativa" esticado** na largura toda no card de `/admin` em 390 px (deveria ser só do tamanho do texto). Screenshot: `admin-390.png`.
4. Diferença leve do protótipo, só para registro: no protótipo o painel escuro do login ocupa cerca de 48% em 1440 (690 px), na implementação 605 px; o topo mostra o nome fantasia e o protótipo mostra a razão social.

### Observações (não são bugs)

- A proteção do último Admin fica nos eventos do model `User`. Um `User::query()->update([...])` em massa passa por fora. Não existe esse uso no M0; vale uma regra de revisão para o M6 (gravar usuários só pelo `PermissionManager`).
- A concorrência de "dois Admins se rebaixando ao mesmo tempo" depende do `lockForUpdate` em MySQL: não verificável em SQLite (C4).
- Logins de usuário inativo ou de empresa suspensa levam o timebox completo (~600 ms cada), como deveriam.

## 4. Testes adicionados (`tests/Feature/QA/`, só testes, sem código de produção)

| Arquivo | Cobre |
|---|---|
| `TenancyRoutesQaTest.php` | 404 antes de 403 em ver/editar/apagar para usuário **sem** permissão; 403 em listar/criar sem permissão; admin da plataforma → 404 em todas as rotas de recurso; usuário de empresa suspensa desconectado nas rotas de recurso; DELETE de perfil de outra empresa → 404; varredura de todas as rotas GET sem dado da empresa B; `/admin` 404 também para o Admin da empresa; `role_id` de outra empresa (QA-03, pulado) |
| `LastAdminQaTest.php` | Último Admin: `delete()` direto no Eloquent, mover para outra empresa, virar admin da plataforma, apagar o perfil Admin, esvaziar ou renomear o perfil Admin, sequência com dois Admins (desativar um protege o outro; reativar libera), editar outros campos continua livre, apagar Admin inativo |
| `PermissionQaTest.php` | "Negar Ver" + "Permitir Criar" mantém o módulo fechado (X4) também no Gate; Ver derivado de ação gravada sem Ver; ação/módulo inexistente gravado no banco é ignorado; perfil vazio = nada; Admin de empresa suspensa e Admin inativo sem `manage-company` nem módulos; admin da plataforma negado em todas as abilities; cache do resolver limpo depois de mudança no perfil |
| `AuthQaTest.php` | Throttle compartilhado entre variações de caixa e espaços; contador limpo depois de login certo; tentativas de inativo contam para o throttle; reset repetido não vaza o throttle do broker; pedido de reset não grava e-mail na auditoria; throttle do `POST /reset-password`; token de outro usuário recusado; token de uso único; remember-me não fura a suspensão da empresa; QA-01 e QA-02 (pulados) |
| `AuditAndSeedQaTest.php` | Auditoria sem senha, token, hash ou e-mail em todos os fluxos do M0; `company_id` da auditoria por empresa; seed idempotente com perfil editado, inativo preservado, 1 admin da plataforma, 2 Admins do sistema; seed não põe e-mail na fila; QA-04 (pulado) |

Total: 47 testes (42 passam, 5 pulados com `skip('BUG QA-NN')`: tire o `skip` junto com a correção).

## 5. Não verificado nesta sessão

- C4 em MySQL/MariaDB (FKs, `lockForUpdate`, JSON, collation).
- C9 no Apache (headers em estáticos, `expose_php`).
- C15 (GitHub Actions) e C16 (deploy no Hostinger, cron, `/up` em produção, domínio P3).
- SMTP real e tempo do timebox contra o bcrypt do servidor.
