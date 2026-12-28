#!/usr/bin/env bash
# Atualiza o EHDA no Hostinger a partir do GitHub, por TAG (recomendação SR-16 do Photo Party).
#
# Uso (via SSH):
#   bash ~/domains/$DOMAIN/ehda/deploy/update.sh v0.1.0     # versão marcada (padrão de produção)
#   bash ~/domains/$DOMAIN/ehda/deploy/update.sh main       # só em emergência
#
# O GitHub Actions compila o front e commita public/build, então aqui só precisa de
# git + composer install + migrations + caches. Usa a chave de deploy ~/.ssh/ehda_deploy
# (Host github-ehda no ~/.ssh/config). Domínio de produção ainda não definido (P3).
# -E (errtrace): o trap ERR também dispara dentro de funções (ex.: composer_run), M-02.
set -Eeuo pipefail

DOMAIN="${DOMAIN:-ehda.uailabs.net}"
PHP=/opt/alt/php83/usr/bin/php
APP="$HOME/domains/$DOMAIN/ehda"
REPO="git@github-ehda:jeffersonlv/EHDA.git"
REF="${1:-}"

[ -n "$REF" ] || { echo "Informe a tag (ex.: v0.1.0) ou 'main' (emergência)."; exit 1; }

cd "$APP"

# Composer do Hostinger, rodando com o PHP 8.3 do site.
COMPOSER_BIN=$(command -v composer || true)
[ -n "$COMPOSER_BIN" ] || { echo "composer não encontrado no servidor"; exit 1; }
composer_run() { "$PHP" "$COMPOSER_BIN" "$@"; }

# 1ª vez: a pasta veio do pacote (sem .git). Vira um checkout do GitHub,
# mantendo .env, storage/ e vendor/ (não rastreados pelo Git).
if [ ! -d .git ]; then
  echo "==> Ligando a pasta ao repositório GitHub"
  git init -q
  git remote add origin "$REPO"
fi

PREV=$(git rev-parse -q --verify HEAD || echo "nenhum")

if [ "$REF" = "main" ]; then
  echo "==> ATENÇÃO: atualizando pelo main (emergência)"
  git fetch -q --depth 1 origin main
  git reset -q --hard origin/main
else
  echo "==> Baixando a tag $REF"
  git fetch -q --depth 1 origin "refs/tags/$REF:refs/tags/$REF"
  git reset -q --hard "refs/tags/$REF"
fi
echo "    $PREV -> $(git rev-parse --short HEAD)"

[ -f public/build/manifest.json ] || { echo "public/build ausente: espere o GitHub Actions terminar o build e rode de novo."; exit 1; }

"$PHP" artisan down --retry=15 || true

# SEC-11: em caso de erro (composer, migration, caches) o site CONTINUA em manutenção:
# código novo com banco antigo não vai ao ar. Corrigir e rodar de novo, ou voltar à tag anterior.
trap 'echo; echo "ERRO no deploy de $REF: o site continua em manutenção (artisan down)."; echo "Corrija e rode de novo, ou volte: bash deploy/update.sh <tag anterior>."' ERR

echo "==> Dependências PHP"
composer_run install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "==> Banco de dados"
"$PHP" artisan migrate --force
"$PHP" artisan migrate --database=pncp --path=database/migrations/pncp --force || echo "AVISO: migrations do pncp não rodaram (banco pncp fora do ar ou não configurado). O restante do EHDA segue."

echo "==> Caches"
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan queue:restart

# Só chega aqui se tudo acima deu certo (set -e): religa o site.
trap - ERR
"$PHP" artisan up

echo
echo "Atualizado: https://$DOMAIN"
