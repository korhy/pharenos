#!/bin/sh
# Development bootstrap for the FrankenPHP container (also used by the worker).
# Makes `docker compose up` produce a ready-to-use app: install dependencies,
# wait for the database, apply migrations, then run the given command
# (FrankenPHP by default).
set -e

cd /app

DB_HOST="${DB_HOST:-database}"
DB_PORT="${DB_PORT:-3306}"

echo "[dev] APP_ENV=${APP_ENV:-dev}"

# 1. Composer dependencies (skip if the bind-mounted vendor/ is already there).
if [ ! -f vendor/autoload_runtime.php ]; then
	echo "[dev] Installing Composer dependencies ..."
	composer install --no-interaction --prefer-dist
fi

# 2. Wait for the database to accept connections.
echo "[dev] Waiting for database at ${DB_HOST}:${DB_PORT} ..."
until php -r 'exit(@fsockopen(getenv("DB_HOST") ?: "database", (int) (getenv("DB_PORT") ?: 3306)) ? 0 : 1);' 2>/dev/null; do
	sleep 2
done
echo "[dev] Database is up."

# 3. Migrations — the schema only ever evolves through them (CDC §5).
#    RUN_MIGRATIONS=auto (default) applies them on boot; =0 skips (the worker sets it).
if [ "${RUN_MIGRATIONS:-auto}" != "0" ]; then
	php bin/console doctrine:database:create --if-not-exists --no-interaction
	php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi

if [ "$#" -gt 0 ]; then
	echo "[dev] Running: $*"
	exec "$@"
fi

echo "[dev] Starting FrankenPHP on :80 ..."
exec frankenphp run --config /etc/frankenphp/Caddyfile
