#!/bin/sh
# Entrypoint for the app, queue and scheduler containers.
set -e

if [ -z "${APP_KEY:-}" ]; then
    cat >&2 <<'EOF'
APP_KEY is not set in .env. Generate one with:

    docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show

and paste the printed value into APP_KEY in .env. Keep a copy somewhere safe:
without it, encrypted data and sessions cannot be read.
EOF
    exit 1
fi

# A storage volume created by an older image may lack folders added since.
mkdir -p storage/app/public storage/app/private storage/logs

# Cache config, routes, views and events for this container's environment.
php artisan optimize --no-interaction --quiet

exec "$@"
