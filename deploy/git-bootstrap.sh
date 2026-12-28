#!/usr/bin/env bash
# git-bootstrap.sh — RODAR UMA VEZ via SSH: transforma a pasta do EHDA no servidor num clone do git,
# para que as próximas atualizações sejam feitas pelo /deploy.php (esquema do UaiLabs).
#   bash git-bootstrap.sh
# Mantém .env, storage/ (arquivos das empresas, sessões, logs), o banco e o link public_html.
set -euo pipefail

DOMAIN="${DOMAIN:-ehda.uailabs.net}"
REPO="${REPO:-git@github.com:jeffersonlv/EHDA.git}"
PHP=/opt/alt/php83/usr/bin/php
SITE="$HOME/domains/$DOMAIN"
APP="$SITE/ehda"
STAMP=$(date +%Y%m%d-%H%M%S)
NEW="$SITE/ehda-git-$STAMP"

[ -d "$APP/.git" ] && { echo "Já é um clone do git: use o /deploy.php."; exit 0; }
[ -f "$APP/.env" ] || { echo "Não achei $APP/.env (instale primeiro com install.sh)."; exit 1; }

COMPOSER=$(command -v composer || true)
[ -n "$COMPOSER" ] || { echo "composer não encontrado no PATH."; exit 1; }

echo "==> Clonando $REPO (branch main)"
git clone --branch main "$REPO" "$NEW"

echo "==> Levando .env e storage/ da versão atual"
cp -p "$APP/.env" "$NEW/.env"
rm -rf "$NEW/storage"
cp -a "$APP/storage" "$NEW/storage"
mkdir -p "$NEW/storage/app/private/companies" "$NEW/storage/framework/"{cache,sessions,views} "$NEW/storage/logs" "$NEW/bootstrap/cache"
chmod -R u+rwX "$NEW/storage" "$NEW/bootstrap/cache"
chmod 600 "$NEW/.env"

echo "==> composer install (sem dev)"
cd "$NEW"
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress

# Token do /deploy.php e caminho do composer (o exec do PHP web tem PATH mínimo).
if ! grep -q '^DEPLOY_TOKEN=' .env; then
  TOKEN=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')
  printf '\nDEPLOY_TOKEN=%s\n' "$TOKEN" >> .env
  NEW_TOKEN=1
fi
grep -q '^DEPLOY_COMPOSER=' .env || printf 'DEPLOY_COMPOSER=%s\n' "$COMPOSER" >> .env

echo "==> Trocando a versão ativa"
mv "$APP" "$SITE/ehda-old-$STAMP"
mv "$NEW" "$APP"
cd "$APP"
"$PHP" artisan migrate --force
"$PHP" artisan migrate --database=pncp --path=database/migrations/pncp --force || echo "AVISO: migrations do pncp não rodaram (banco pncp fora do ar ou não configurado). O restante do EHDA segue."
"$PHP" artisan optimize:clear
"$PHP" artisan optimize

echo
echo "Pronto. A pasta $APP agora é um clone do git (branch main)."
echo "Versão anterior guardada em: $SITE/ehda-old-$STAMP"
if [ "${NEW_TOKEN:-0}" = "1" ]; then
  echo
  echo "Endereço do deploy (guarde num lugar seguro; não aparece de novo):"
  echo "  https://$DOMAIN/deploy.php?token=$TOKEN"
fi
