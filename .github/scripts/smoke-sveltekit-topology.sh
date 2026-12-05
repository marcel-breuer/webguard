#!/usr/bin/env sh

set -eu

project_name="${SMOKE_PROJECT_NAME:-webguard-sveltekit-smoke}"
network_name="${WEBGUARD_NETWORK:-${project_name}-network}"
compose="docker compose --project-name ${project_name} -f docker-compose.yml"

cleanup() {
    $compose logs --no-color || true
    $compose down --volumes --remove-orphans || true
    docker network rm "$network_name" || true
}

trap cleanup EXIT INT TERM

docker network create "$network_name"

export WEBGUARD_NETWORK="$network_name"
export APP_KEY="${APP_KEY:-base64:2fl+Ktvkfl+Fuz4Qp/A75G2RTiWVA/ZoKZvp6fiiM10=}"
export MARKETING_URL="${MARKETING_URL:-https://marketing.webguard.test}"
export APP_URL="${APP_URL:-http://gateway:8080}"
export MAIL_MAILER="${MAIL_MAILER:-log}"
smoke_secret() {
    od -An -N32 -tx1 /dev/urandom | tr -d ' \n'
}
export DB_PASSWORD="${DB_PASSWORD:-$(smoke_secret)}"
export REDIS_PASSWORD="${REDIS_PASSWORD:-$(smoke_secret)}"
export MARIADB_ROOT_PASSWORD="${MARIADB_ROOT_PASSWORD:-$(smoke_secret)}"
$compose config --quiet

$compose build php frontend gateway queue-default
$compose up --no-build --detach --wait --wait-timeout 180 php frontend gateway schedule queue-default mysql redis

assert_service_healthy() {
    service="$1"
    container_id="$($compose ps --quiet "$service")"

    if [ -z "$container_id" ]; then
        printf 'Expected a running container for service %s.\n' "$service" >&2
        return 1
    fi

    healthcheck="$(docker inspect --format '{{if .Config.Healthcheck}}configured{{else}}missing{{end}}' "$container_id")"

    if [ "$healthcheck" != "configured" ]; then
        printf 'Expected service %s to define a Docker healthcheck.\n' "$service" >&2
        return 1
    fi

    health_status="$(docker inspect --format '{{.State.Health.Status}}' "$container_id")"

    if [ "$health_status" != "healthy" ]; then
        printf 'Expected service %s to be healthy, got %s.\n' "$service" "$health_status" >&2
        return 1
    fi
}

assert_service_healthy php
assert_service_healthy frontend
assert_service_healthy gateway
assert_service_healthy schedule
assert_service_healthy queue-default
assert_service_healthy mysql
assert_service_healthy redis

$compose exec --no-TTY gateway wget --quiet --output-document=/dev/null http://127.0.0.1:8080/_health/gateway
$compose exec --no-TTY gateway wget --quiet --output-document=/dev/null http://127.0.0.1:8080/_health/frontend
$compose exec --no-TTY gateway wget --quiet --output-document=/dev/null http://127.0.0.1:8080/_health/laravel
$compose exec --no-TTY queue-default healthcheck-queue
$compose exec --no-TTY schedule php artisan schedule:list --no-interaction --no-ansi
