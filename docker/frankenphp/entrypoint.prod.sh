#!/bin/sh
# Production boot for the FrankenPHP image (preprod and prod run the same image).
#
#   APP_MODE=web (default)  cache → database → migrations → FrankenPHP on :8080
#   APP_MODE=worker         cache → wait for the database → messenger:consume
#
# Migrations only run in web mode, so a web + worker pair never migrates twice.
set -eu

APP_DIR=/app
VAR_DIR="${APP_DIR}/var"
APP_MODE="${APP_MODE:-web}"

log() {
	printf '[entrypoint:%s] %s\n' "${APP_MODE}" "$1"
}

ensure_directories() {
	# var/storage holds the uploaded photos — mount a persistent volume there.
	mkdir -p "${VAR_DIR}/cache" "${VAR_DIR}/log" "${VAR_DIR}/share" "${VAR_DIR}/storage"
}

fix_permissions() {
	[ "${APP_FIX_PERMISSIONS:-1}" = "1" ] || return 0
	chown -R www-data:www-data "${VAR_DIR}"
	chmod -R ug+rwX "${VAR_DIR}"
}

run_cache_refresh() {
	[ "${APP_CLEAR_CACHE:-1}" = "1" ] || return 0
	log "Clearing and warming the Symfony cache"
	php bin/console cache:clear --env=prod --no-debug --no-warmup
	php bin/console cache:warmup --env=prod --no-debug
}

# Pre-fetch every icon used in the templates, so requests never hit the Iconify API.
# Non-fatal: on a network hiccup icons fall back to on-demand fetching.
warm_icons() {
	[ "${APP_WARM_ICONS:-1}" = "1" ] || return 0
	log "Warming the icon cache"
	php bin/console ux:icons:warm-cache --env=prod --no-debug || log "Icon warmup failed — icons will be fetched on demand"
}

# The container may boot before the database accepts connections. `database:create
# --if-not-exists` is the cheapest call that proves it is reachable. Bounded, so a
# genuine misconfiguration still fails the boot.
DB_ATTEMPTS=30
DB_RETRY_SECONDS=2

wait_for_database() {
	attempt=1
	while [ "${attempt}" -le "${DB_ATTEMPTS}" ]; do
		if php bin/console doctrine:database:create --if-not-exists --env=prod --no-debug >/dev/null 2>&1; then
			log "Database reachable"
			return 0
		fi
		log "Database unreachable (attempt ${attempt}/${DB_ATTEMPTS}) — retrying in ${DB_RETRY_SECONDS}s"
		attempt=$((attempt + 1))
		sleep "${DB_RETRY_SECONDS}"
	done
	log "Database still unreachable after ${DB_ATTEMPTS} attempts — check DATABASE_URL"
	return 1
}

# The schema only ever evolves through migrations (CDC §5) — never schema:update.
run_migrations() {
	[ "${APP_RUN_MIGRATIONS:-1}" = "1" ] || return 0
	log "Running Doctrine migrations"
	php bin/console doctrine:migrations:migrate --env=prod --no-debug --no-interaction --allow-no-migration
}

cd "${APP_DIR}"

ensure_directories
fix_permissions
run_cache_refresh

case "${APP_MODE}" in
	web)
		warm_icons
		wait_for_database
		run_migrations
		fix_permissions
		log "Starting FrankenPHP on :8080"
		exec docker-php-entrypoint --config /etc/frankenphp/Caddyfile --adapter caddyfile
		;;
	worker)
		wait_for_database
		fix_permissions
		log "Starting the Messenger worker"
		# --time-limit: the container restarts hourly (restart policy), releasing memory.
		exec su -s /bin/sh www-data -c "php bin/console messenger:consume --all --exclude-receivers=failed --time-limit=3600 --memory-limit=200M --env=prod --no-debug"
		;;
	*)
		log "Unknown APP_MODE '${APP_MODE}' (expected web or worker)"
		exit 1
		;;
esac
