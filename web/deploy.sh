#!/usr/bin/env bash
# Deploy the committed web/ tree to the server over SSH (no rsync/Node needed there).
# Server layout (~ = home):  ~/termtime/{app, previous, shared/{.env,storage,well-known}, backups}
# The web document root (~/public_html/termtime/public) is a symlink to ~/termtime/app/public.
# `app` is a REAL directory swapped by rename, never a symlink: the host's PHP opcache has
# revalidate_path=0 and keeps serving old code behind a changed symlink.
# Idempotent; aborts on first failure. Roll back with: ssh HOST 'cd termtime && mv app broken && mv previous app'
set -euo pipefail

HOST="${TERMTIME_HOST:-itdeskio}"
BASE="${TERMTIME_DIR:-termtime}"
cd "$(dirname "$0")"

if [ -n "$(git status --porcelain -- .)" ]; then
  echo "warning: uncommitted changes in web/ are NOT deployed (only HEAD is)" >&2
fi

git -C "$(git rev-parse --show-toplevel)" archive --format=tar HEAD:web | ssh "${HOST}" "set -e
  cd '${BASE}' && rm -rf next && mkdir -p next shared/storage shared/well-known
  tar -x -C next"

ssh "${HOST}" "set -e
  cd '${BASE}'
  test -f shared/.env || { echo 'missing ${BASE}/shared/.env' >&2; exit 1; }
  cd next
  ln -sfn ../shared/.env .env
  rm -rf storage && ln -sfn ../shared/storage storage
  ln -sfn ../../shared/well-known public/.well-known
  mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
  composer install --no-dev -o --no-interaction
  rm -f bootstrap/cache/*.php
  cd ..
  rm -rf previous
  if [ -d app ]; then mv app previous; fi
  mv next app
  cd app
  php artisan migrate --force
  php artisan optimize
  echo 'deployed' \$(git -C /dev/null rev-parse 2>/dev/null; date -u +%FT%TZ)"
