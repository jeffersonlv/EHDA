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
| E-mail | `MAIL_MAILER=log` (alertas por e-mail pausados) |

## Usuários de demonstração

Senha única: `SEED_PASSWORD` do `.env` do servidor (não versionada).

- `admin@ehda.test`: admin da plataforma
- `a1@empresa-a.test` (admin), `a2@empresa-a.test` (operador), `inativo@empresa-a.test` (inativo): empresa A
- `b1@empresa-b.test` (admin), `b2@empresa-b.test` (gestor): empresa B

## Atualizar

1. Gerar o pacote: `git archive` + `composer install --no-dev --optimize-autoloader` + `public/build` → `ehda-release.tar.gz`.
2. `scp -P 65002 ehda-release.tar.gz u671917614@195.179.239.64:~/` (atenção: destino `:~/`).
3. No servidor: `bash ~/install.sh` (idempotente: migra, não recarrega a demonstração se já houver empresas).

Primeiro deploy: as migrations M0–M5a rodaram em MySQL sem erro (primeiro teste real fora do SQLite).
