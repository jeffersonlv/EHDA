# Homologação (ehda.uailabs.net)

Ambiente de demonstração para o cliente, no ar desde 02/12/2026 (M0–M5a).

| Item | Valor |
|---|---|
| Endereço | https://ehda.uailabs.net (SSL ativo, HTTPS forçado, robôs bloqueados) |
| Hospedagem | Hostinger, conta `u671917614`, PHP 8.3 (`/opt/alt/php83/usr/bin/php`) |
| Aplicação | `~/domains/ehda.uailabs.net/ehda`; `public_html` aponta para `ehda/public` |
| Backup do protótipo antigo | `~/domains/ehda.uailabs.net/public_html-original-<data>` |
| Banco | MySQL `u671917614_ehda` (usuário `u671917614_ehda`, host 127.0.0.1); senha só no `.env` do servidor |
| Ambiente | `APP_ENV=staging`, `APP_DEBUG=false`, `DEMO_SEED=true` (dados fictícios das empresas A e B) |
| Cron | `* * * * * php artisan schedule:run` (status dos editais + fila), criado pelo conector da Hostinger |
| E-mail | Caixa **ehda@uailabs.net** (plano de e-mail do domínio, criada em 04/12/2026 pelo conector). `.env`: `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps`, `MAIL_HOST=smtp.hostinger.com`, `MAIL_PORT=465`, usuário e remetente `ehda@uailabs.net`. Envio validado com `ehda:mail-test` em 04/12/2026. Resumo diário às 8h (fuso da empresa) pelo cron |

## Usuários de demonstração

Senha única: `SEED_PASSWORD` do `.env` do servidor (não versionada).

- `admin@ehda.test`: admin da plataforma
- `a1@empresa-a.test` (admin), `a2@empresa-a.test` (operador), `inativo@empresa-a.test` (inativo): empresa A
- `b1@empresa-b.test` (admin), `b2@empresa-b.test` (gestor): empresa B

## Atualizar (esquema do UaiLabs: git + /deploy.php)

Desde 02/12/2026 a pasta da aplicação no servidor é um **clone do git** (branch `main`) e as atualizações são feitas pelo navegador:

- **Deploy completo:** `https://ehda.uailabs.net/deploy.php?token=…&all` (git pull + composer install --no-dev + migrate + optimize). O token fica em `DEPLOY_TOKEN` no `.env` do servidor.
- **Logs:** botões "Log de erros" (exceções e 500, de `storage/logs/laravel*.log`) e "Log de acesso" (uma linha por requisição no formato nginx, de `storage/logs/access-*.log`, com filtro "Só 4xx e 5xx"). Só leitura; o log de acesso não guarda query string.
- A demonstração não é recarregada pelo navegador. Para recriar os dados, use o SSH no servidor (`php artisan migrate:fresh --seed --force`, só com `APP_ENV=staging` e `DEMO_SEED=true`).
- `public/build` vai versionado no git; o servidor não precisa de Node.

**Preparo único (já feito ou a fazer uma vez via SSH):** `bash deploy/git-bootstrap.sh` — clona o repositório (a chave SSH da conta Hostinger precisa ter acesso de leitura ao `jeffersonlv/EHDA`), leva `.env` e `storage/`, instala o vendor, gera o `DEPLOY_TOKEN` e troca a versão ativa.

**Alternativa sem git** (pacote): `deploy/install.sh` com `ehda-release.tar.gz` enviado por `scp -P 65002 … :~/`.

Primeiro deploy: as migrations M0–M5a rodaram em MySQL sem erro (primeiro teste real fora do SQLite).
