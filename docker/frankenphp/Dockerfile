# ─── FrankenPHP (PHP 8.5 + Caddy) — LOCAL DEVELOPMENT image ───────────────────
# FrankenPHP bundles Caddy + PHP in a single container (no nginx / php-fpm).
# This image is for `docker compose up` only. Production uses Dockerfile.prod.
FROM dunglas/frankenphp:php8.5

# install-php-extensions ships with the FrankenPHP image and compiles the right
# extensions for the current architecture (amd64 / arm64).
# exif: stripping GPS metadata from uploaded photos (CDC §9, security).
RUN install-php-extensions \
    pdo_mysql \
    intl \
    zip \
    opcache \
    gd \
    exif

# Development OPcache: revalidate on every request so code edits are picked up
# immediately (the app source is bind-mounted).
RUN { \
      echo "opcache.enable=1"; \
      echo "opcache.enable_cli=0"; \
      echo "opcache.validate_timestamps=1"; \
      echo "opcache.revalidate_freq=0"; \
    } > /usr/local/etc/php/conf.d/opcache-dev.ini

# Dev PHP settings. Uploads: photos are capped at 5 MB each (CDC §7), several per request.
RUN { \
      echo "memory_limit=512M"; \
      echo "upload_max_filesize=6M"; \
      echo "post_max_size=32M"; \
      echo "date.timezone=Europe/Paris"; \
    } > /usr/local/etc/php/conf.d/dev.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Bootstraps the app on boot (composer install, wait for DB, migrations) then
# hands off to FrankenPHP.
COPY docker/frankenphp/dev-entrypoint.sh /usr/local/bin/dev-entrypoint
RUN chmod +x /usr/local/bin/dev-entrypoint

ENTRYPOINT ["dev-entrypoint"]
