#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../../backend"

if [[ -f bootstrap/cache/config.php ]]; then
  echo "A configuração do backend está em cache; rode php artisan config:clear antes dos testes." >&2
  exit 1
fi

pasta="$(mktemp -d)"
trap 'rm -rf "$pasta"' EXIT
touch "$pasta/e2e.sqlite"
mkdir -p "$pasta/storage/app/private" "$pasta/storage/app/public" "$pasta/storage/logs" "$pasta"/storage/framework/{cache/data,sessions,views}

export APP_ENV=testing APP_DEBUG=false APP_URL=http://127.0.0.1:8000
APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
export APP_KEY
export FRONTEND_URL=http://127.0.0.1:3010 FRONTEND_ALLOWED_ORIGINS=http://127.0.0.1:3010
export DB_CONNECTION=sqlite DB_DATABASE="$pasta/e2e.sqlite"
export LARAVEL_STORAGE_PATH="$pasta/storage" CACHE_STORE=file SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export LOG_CHANNEL=stderr EMAIL_DNS_CHECK=false DJEN_SYNC_ENABLED=false PHP_CLI_SERVER_WORKERS=4

php -d variables_order=EGPCS artisan migrate --force --quiet
php -d variables_order=EGPCS artisan db:seed --force --quiet
php -d variables_order=EGPCS artisan tinker --execute='require "../frontend/e2e/dados.php";'

cd public
php -d variables_order=EGPCS -d upload_max_filesize=12M -d post_max_size=110M -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
servidor=$!
trap 'kill "$servidor" 2>/dev/null || true; rm -rf "$pasta"' EXIT
trap 'exit 0' INT TERM
wait "$servidor"
