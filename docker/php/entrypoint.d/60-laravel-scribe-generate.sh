#!/usr/bin/env sh
set -eu

if [ "${AUTORUN_LARAVEL_SCRIBE_GENERATE:-true}" != "true" ]; then
  exit 0
fi

APP_BASE_DIR="${APP_BASE_DIR:-/var/www/html}"

if [ ! -f "$APP_BASE_DIR/artisan" ]; then
  echo "Artisan file not found in $APP_BASE_DIR; could not generate /api/reference." >&2
  exit 0
fi

if ! php "$APP_BASE_DIR/artisan" webguard:generate-api-reference; then
  echo "Failed to generate /api/reference; continuing container startup." >&2
fi
