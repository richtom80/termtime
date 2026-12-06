#!/usr/bin/env bash
# Deploy the committed web/ tree to the server over SSH (no rsync/Node needed there).
# Layout on the server:  ~/termtime/{shared/.env, shared/storage, releases/<ts>, current -> releases/<ts>}
# The web document root is ~/termtime/current/public. Idempotent; aborts on first failure.
set -euo pipefail

HOST="${TERMTIME_HOST:-itdeskio}"
BASE="${TERMTIME_DIR:-termtime}"
KEEP=5
TS="$(date -u +%Y%m%d%H%M%S)"
cd "$(dirname "$0")"

if [ -n "$(git status --porcelain -- .)" ]; then
  echo "warning: uncommitted changes in web/ are NOT deployed (only HEAD is)" >&2
fi

git -C "$(git rev-parse --show-toplevel)" archive --format=tar HEAD:web | ssh "${HOST}" "set -e
  mkdir -p '${BASE}/releases/${TS}' '${BASE}/shared/storage'
  tar -x -C '${BASE}/releases/${TS}'"

ssh "${HOST}" "set -e
  cd '${BASE}'
  test -f shared/.env || { echo 'missing ${BASE}/shared/.env' >&2; exit 1; }
  cd 'releases/${TS}'
  ln -sfn ../../shared/.env .env
  rm -rf storage && ln -sfn ../../shared/storage storage
  mkdir -p ../../shared/well-known && ln -sfn ../../../shared/well-known public/.well-known
  mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
  composer install --no-dev -o --no-interaction
  php artisan migrate --force
  php artisan optimize
  cd ../..
  ln -sfn 'releases/${TS}' current.new && mv -Tf current.new current
  ls -1dt releases/* | tail -n +$((KEEP + 1)) | xargs -r rm -rf
  echo 'deployed ${TS}'"
