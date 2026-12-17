# syntax=docker/dockerfile:1.7
# =====================================================================
# Social Publisher — Dockerfile multi-stage
#
# Targets:
#   dev             → desarrollo (vendor con require-dev, PCOV, OPcache que revisa cambios)
#   prod            → web: Laravel Octane sobre FrankenPHP (sirve PHP y estáticos)
#   prod_horizon    → colas (Horizon)
#   prod_scheduler  → tareas programadas (schedule:work)
#
# Producción construye UNA imagen en CI (GitHub Actions → GHCR) y el droplet solo
# hace pull. 
# =====================================================================

ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1.13.6-php8.5.13-trixie
ARG COMPOSER_IMAGE=composer:2.11.3
ARG NODE_IMAGE=node:24.22.3-bookworm-slim

# Alias de etapa para poder copiar el binario de Composer (COPY --from no acepta ARG directo).
FROM ${COMPOSER_IMAGE} AS composer_bin

# --------------------------------------
# Etapa 1: base PHP común a todos los targets
# --------------------------------------
FROM ${FRANKENPHP_IMAGE} AS php_base

# 💡 Decisión: Debian (trixie) y no Alpine. FrankenPHP recomienda glibc: con musl,
# PHP en modo hilos (worker de Octane) es notablemente más lento.

# install-php-extensions viene incluido en la imagen de FrankenPHP y resuelve solo
# las librerías del sistema que cada extensión necesita.
# 💡 Decisión: "opcache" NO se instala: desde PHP 8.5 viene compilado en el núcleo
# (instalarlo falla). Solo se ajustan sus valores en los .ini de cada entorno.
RUN install-php-extensions \
        pdo_pgsql \
        redis \
        intl \
        bcmath \
        pcntl \
        zip \
        gd \
        exif \
    && apt-get update \
    && apt-get install -y --no-install-recommends curl unzip ffmpeg \
    && rm -rf /var/lib/apt/lists/*
# 💡 Decisión: ffmpeg (Debian) para validar y convertir videos al formato de cada red (pbmedia/laravel-ffmpeg).

# Parches de seguridad de Debian que la imagen base aún no incluye. Va en su propia capa y depende
# de APT_UPGRADE_DATE: el CI le pasa la fecha del día, así la caché de capas no deja la imagen con
# paquetes viejos (la capa de extensiones, la lenta, sigue en caché).
ARG APT_UPGRADE_DATE=manual
RUN echo "Parches de Debian al ${APT_UPGRADE_DATE}" \
    && apt-get update \
    && apt-get -y upgrade \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini "$PHP_INI_DIR/conf.d/10-app.ini"

# Usuario sin root. www-data ya existe en Debian.
# 💡 Decisión: setcap permite a FrankenPHP escuchar en 80/443 sin ser root.
RUN setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data /data/caddy /config/caddy

WORKDIR /app

COPY docker/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY docker/Caddyfile /etc/frankenphp/Caddyfile.octane
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

ENTRYPOINT ["docker-entrypoint.sh"]

# --------------------------------------
# Etapa 2: dependencias PHP de producción
# --------------------------------------
FROM php_base AS vendor_prod

COPY --from=composer_bin /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./

# 💡 Decisión: Composer corre DENTRO de la imagen PHP real, sin --ignore-platform-reqs.
# Si falta una extensión, el build falla aquí y no en producción.
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-scripts \
        --no-autoloader \
        --prefer-dist

# --------------------------------------
# Etapa 3: assets del frontend (Vite)
# --------------------------------------
FROM ${NODE_IMAGE} AS assets

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci --no-audit --no-fund

# Solo lo que Vite necesita para compilar (mejor caché de capas que COPY . .).
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
# 💡 Decisión: Tailwind solo genera las clases que encuentra en los archivos de @source
# (resources/css/app.css). Las vistas de Filament también son fuente del tema del panel.
COPY --from=vendor_prod /app/vendor ./vendor

RUN npm run build

# --------------------------------------
# Etapa 4: imagen de PRODUCCIÓN (web: Octane + FrankenPHP)
# --------------------------------------
FROM php_base AS prod

COPY docker/php/php-prod.ini "$PHP_INI_DIR/conf.d/90-prod.ini"

COPY --from=composer_bin /usr/bin/composer /usr/bin/composer
COPY --from=vendor_prod /app/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --from=assets /app/public/build ./public/build

# 💡 Decisión: el autoloader se genera al final, con el código ya copiado
# (classmap autoritativo = sin búsquedas en disco por clase).
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && rm /usr/bin/composer \
    && rm -rf bootstrap/cache/*.php \
    && mkdir -p storage/framework/cache/data storage/framework/sessions \
                storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENV APP_ENV=production

EXPOSE 80 443

# 💡 Decisión: healthcheck HTTP real contra /up (Laravel), que falla si la app no responde.
HEALTHCHECK --interval=15s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS http://127.0.0.1/up > /dev/null || exit 1

CMD ["php", "artisan", "octane:frankenphp", \
     "--host=0.0.0.0", "--port=80", "--admin-port=2019", \
     "--caddyfile=/etc/frankenphp/Caddyfile.octane", \
     "--workers=8", "--max-requests=2000"]

# --------------------------------------
# Etapa 5: COLAS (Horizon) — misma imagen que prod, otro proceso
# --------------------------------------
FROM prod AS prod_horizon

# 💡 Decisión: NO se deshabilita proc_open: Horizon lanza sus workers con él.
HEALTHCHECK --interval=30s --timeout=10s --start-period=30s --retries=3 \
    CMD php artisan horizon:status | grep -q running || exit 1

CMD ["php", "artisan", "horizon"]

# --------------------------------------
# Etapa 6: SCHEDULER — misma imagen que prod, otro proceso
# --------------------------------------
FROM prod AS prod_scheduler

HEALTHCHECK NONE

CMD ["php", "artisan", "schedule:work"]

# --------------------------------------
# Etapa 7: DESARROLLO
# El código llega por bind mount (docker-compose.dev.yml); aquí solo va el runtime.
# --------------------------------------
FROM php_base AS dev

# PCOV: cobertura rápida para Pest y su mutation testing (más liviano que Xdebug).
RUN install-php-extensions pcov

COPY docker/php/php-dev.ini "$PHP_INI_DIR/conf.d/90-dev.ini"
COPY --from=composer_bin /usr/bin/composer /usr/bin/composer

# 💡 Decisión: en dev el contenedor corre con el MISMO UID/GID que el usuario del host
# (WSL), para que el bind mount sea escribible sin chmod 777 ni chown al arrancar.
# vendor y node_modules también llegan por el bind mount (make setup los instala
# DENTRO del contenedor, así que las versiones de PHP y extensiones coinciden).
ARG UID=1000
ARG GID=1000
RUN groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" www-data \
    && chown -R www-data:www-data /data/caddy /config/caddy

ENV APP_ENV=local

USER www-data

EXPOSE 80

HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=5 \
    CMD curl -fsS http://127.0.0.1/up > /dev/null || exit 1

# --watch: FrankenPHP recarga los workers al cambiar el código (watcher nativo, sin Node).
CMD ["php", "artisan", "octane:frankenphp", \
     "--host=0.0.0.0", "--port=80", "--admin-port=2019", \
     "--caddyfile=/etc/frankenphp/Caddyfile.octane", \
     "--workers=2", "--max-requests=500", "--watch"]
