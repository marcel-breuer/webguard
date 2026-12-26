#!/bin/bash
set -euo pipefail

SERVICE="php"
USER_ID=$(id -u)
GROUP_ID=$(id -g)
WEBGUARD_NETWORK="${WEBGUARD_NETWORK:-webguard-network}"
export USER_ID GROUP_ID WEBGUARD_NETWORK

compose() {
  docker compose -f docker-compose.yml -f docker-compose.override.yml "$@"
}

echo "Starting local development environment..."
rm -f bootstrap/cache/*.php
docker network inspect "${WEBGUARD_NETWORK}" >/dev/null 2>&1 || docker network create "${WEBGUARD_NETWORK}" >/dev/null
if [ ! -f vendor/autoload.php ]; then
  # The regular entrypoint needs an installed application.
  compose run --rm --build --no-deps --entrypoint composer "${SERVICE}" install --no-interaction --prefer-dist
fi
compose up -d --build
echo "Local development environment started."

if [ "$(compose exec -T "${SERVICE}" printenv AUTORUN_LARAVEL_SCRIBE_GENERATE)" = "true" ]; then
  if ! compose exec -T "${SERVICE}" php artisan webguard:generate-api-reference; then
    echo "Failed to generate /api/reference; continuing to the development shell." >&2
  fi
fi

echo "Connecting to shell in container ${SERVICE} ..."
if compose exec -T "${SERVICE}" sh -lc "command -v bash >/dev/null 2>&1"; then
  compose exec "${SERVICE}" bash
  exit 0
fi

compose exec "${SERVICE}" sh
