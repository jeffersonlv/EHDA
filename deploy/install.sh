#!/usr/bin/env bash
# Primeira instalação do EHDA no Hostinger (ADR-0014).
#
# Uso (via SSH), depois de enviar os arquivos para a pasta home (~) com scp:
#   bash ~/install.sh
#
# Espera encontrar na home (~):
#   - ehda-release.tar.gz  (código + vendor + public/build, sem segredos)
#   - ehda.env             (só na 1ª instalação: .env de produção; é apagado daqui após o uso)
#
# O que faz:
#   1. extrai o release em ~/domains/$DOMAIN/ehda (fora da web)
#   2. preserva .env e storage/ de instalações anteriores
#   3. troca public_html por um link para ehda/public (só a pasta public fica exposta)
#   4. migrations + caches (sem seeders: produção usa ehda:create-admin e ehda:create-company)
#   5. cria o administrador da plataforma se ainda não existir (pede a senha no terminal)
#
# Domínio de produção ainda não definido (P3): ajuste DOMAIN antes de usar.
set -euo pipefail

DOMAIN="${DOMAIN:-ehda.uailabs.net}"
PHP=/opt/alt/php83/usr/bin/php
SITE="$HOME/domains/$DOMAIN"
APP="$SITE/ehda"
WEB="$SITE/public_html"
STAMP=$(date +%Y%m%d-%H%M%S)

[ -x "$PHP" ] || { echo "PHP 8.3 não encontrado em $PHP"; exit 1; }

RELEASE="$HOME/ehda-release.tar.gz"
[ -f "$RELEASE" ] || { echo "Envie ehda-release.tar.gz para ~ primeiro."; exit 1; }

echo "==> Extraindo release"
NEW="$SITE/ehda-$STAMP"
mkdir -p "$NEW"
tar -xzf "$RELEASE" -C "$NEW"

# .env: reaproveita o atual; na 1ª vez usa o ~/ehda.env enviado.
if [ -f "$APP/.env" ]; then
  cp -p "$APP/.env" "$NEW/.env"
  rm -f "$HOME/ehda.env"
elif [ -f "$HOME/ehda.env" ]; then
  mv "$HOME/ehda.env" "$NEW/.env"
else
  echo "Nenhum .env encontrado: envie ehda.env para ~."; exit 1
fi
chmod 600 "$NEW/.env"

# storage/: arquivos das empresas, logs e sessões ficam entre versões.
if [ -d "$APP/storage" ]; then
  rm -rf "$NEW/storage"
  mv "$APP/storage" "$NEW/storage"
fi
mkdir -p "$NEW/storage/app/private/companies" "$NEW/storage/framework/"{cache,sessions,views} "$NEW/storage/logs" "$NEW/bootstrap/cache"
chmod -R u+rwX "$NEW/storage" "$NEW/bootstrap/cache"

# Troca a versão ativa.
[ -d "$APP" ] && mv "$APP" "$SITE/ehda-old-$STAMP"
mv "$NEW" "$APP"
rm -f "$RELEASE"
ls -1dt "$SITE"/ehda-old-* 2>/dev/null | tail -n +3 | xargs -r rm -rf

# public_html -> ehda/public (o resto do código fica fora da web).
if [ ! -L "$WEB" ]; then
  echo "==> Trocando public_html por link para ehda/public"
  [ -d "$WEB" ] && mv "$WEB" "$SITE/public_html-original-$STAMP"
  ln -s "$APP/public" "$WEB"
fi

cd "$APP"

if ! grep -q '^APP_KEY=base64:' .env; then
  echo "==> Gerando APP_KEY"
  "$PHP" artisan key:generate --force
fi

echo "==> Banco de dados"
# O painel (M6a) usa funções de janela: exige MySQL 8.0+ ou MariaDB 10.2+.
DBVER=$("$PHP" artisan tinker --execute='echo DB::selectOne("select version() as v")->v;' 2>/dev/null | tail -1)
echo "    Versão do banco: ${DBVER:-desconhecida}"
case "$DBVER" in
  5.*) echo "MySQL $DBVER não suporta funções de janela (precisa 8.0+ ou MariaDB 10.2+)."; exit 1 ;;
esac

# RESEED=1 (só homologação de demonstração): apaga TUDO e recarrega os dados fictícios.
if [ "${RESEED:-0}" = "1" ]; then
  if grep -q '^APP_ENV=staging' .env && grep -q '^DEMO_SEED=true' .env; then
    echo "==> RESEED=1: recriando o banco de demonstração (dados atuais serão apagados)"
    "$PHP" artisan migrate:fresh --force
  else
    echo "RESEED=1 só é permitido em homologação de demonstração (APP_ENV=staging, DEMO_SEED=true)."; exit 1
  fi
fi
"$PHP" artisan migrate --force
"$PHP" artisan migrate --database=pncp --path=database/migrations/pncp --force || echo "AVISO: migrations do pncp não rodaram (banco pncp fora do ar ou não configurado). O restante do EHDA segue."

# Homologação de demonstração (APP_ENV=staging + DEMO_SEED=true): carrega os dados fictícios uma vez.
if grep -q '^APP_ENV=staging' .env && grep -q '^DEMO_SEED=true' .env; then
  if ! "$PHP" artisan tinker --execute='exit(App\Models\Company::query()->exists() ? 0 : 1);' >/dev/null 2>&1; then
    echo "==> Dados de demonstração (homologação)"
    "$PHP" artisan db:seed --force
  fi
fi

echo "==> Caches de produção"
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

if ! "$PHP" artisan tinker --execute='exit(App\Models\User::where("is_platform_admin", true)->exists() ? 0 : 1);' >/dev/null 2>&1; then
  echo "==> Criando administrador da plataforma"
  [ -t 0 ] || { echo "Sem terminal: rode depois '$PHP artisan ehda:create-admin <email>'."; exit 0; }
  read -r -p "E-mail do administrador: " ADMIN_EMAIL
  "$PHP" artisan ehda:create-admin "$ADMIN_EMAIL"
fi

# Versões antigas: mantém só a última, para rollback.
ls -dt "$SITE"/ehda-old-* 2>/dev/null | tail -n +2 | xargs -r rm -rf

echo
echo "Pronto: https://$DOMAIN"
echo "Cron (hPanel > Avançado > Cron Jobs), a cada minuto:"
echo "  $PHP $APP/artisan schedule:run"
echo "Empresas: $PHP $APP/artisan ehda:create-company"
