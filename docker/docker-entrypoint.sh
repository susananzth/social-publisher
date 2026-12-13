#!/bin/sh
# =====================================================================
# Social Publisher — entrypoint común a todos los contenedores PHP
# (app, horizon, scheduler, migrate). Termina con exec "$@" para que el
# proceso principal sea PID 1 y reciba las señales (cierre ordenado).
# =====================================================================
set -e

log() {
    echo "[$(date +'%Y-%m-%d %H:%M:%S')] [entrypoint] $1"
}

log "Iniciando contenedor (APP_ENV=${APP_ENV:-?}): $*"

# Comandos de un solo uso sin dependencias (composer install, key:generate) no
# necesitan BD ni Redis: make los lanza con SKIP_SERVICE_WAIT=1.
if [ "${SKIP_SERVICE_WAIT:-0}" = "1" ]; then
    exec "$@"
fi

# ---------------------------------------------------------
# 1. Esperar a PostgreSQL
# 💡 Decisión: depends_on con service_healthy ya ordena el arranque, pero no cubre
# reinicios de la BD con la app viva ni el primer arranque lento del volumen.
# ---------------------------------------------------------
if [ -n "${DB_HOST:-}" ]; then
    TIMEOUT=60
    COUNTER=0
    until php -r "try { new PDO('pgsql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: 5432) . ';dbname=' . getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD')); } catch (Throwable \$e) { exit(1); }" > /dev/null 2>&1; do
        if [ "$COUNTER" -ge "$TIMEOUT" ]; then
            log "ERROR: PostgreSQL no respondió en ${TIMEOUT} intentos."
            exit 1
        fi
        log "Esperando a PostgreSQL ($COUNTER/$TIMEOUT)..."
        sleep 2
        COUNTER=$((COUNTER + 1))
    done
    log "PostgreSQL OK."
fi

# ---------------------------------------------------------
# 2. Esperar a Redis (colas, sesiones, locks)
# ---------------------------------------------------------
if [ -n "${REDIS_HOST:-}" ]; then
    TIMEOUT=30
    COUNTER=0
    until php -r "try { \$r = new Redis(); \$r->connect(getenv('REDIS_HOST'), (int) (getenv('REDIS_PORT') ?: 6379), 2); if (getenv('REDIS_PASSWORD')) { \$r->auth(getenv('REDIS_PASSWORD')); } \$r->ping(); } catch (Throwable \$e) { exit(1); }" > /dev/null 2>&1; do
        if [ "$COUNTER" -ge "$TIMEOUT" ]; then
            log "ERROR: Redis no respondió en ${TIMEOUT} intentos."
            exit 1
        fi
        sleep 1
        COUNTER=$((COUNTER + 1))
    done
    log "Redis OK."
fi

# ---------------------------------------------------------
# 3. Producción y staging: cachés de Laravel
# 💡 Decisión: aquí NO se migra. Las migraciones las corre el servicio "migrate"
# una sola vez por despliegue (con backup previo); un reinicio nunca toca el esquema.
# ---------------------------------------------------------
if [ "${APP_ENV:-}" = "production" ] || [ "${APP_ENV:-}" = "staging" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    log "Cachés de producción listas."

# ---------------------------------------------------------
# 4. Desarrollo
# ---------------------------------------------------------
else
    mkdir -p storage/framework/cache/data storage/framework/sessions \
             storage/framework/views storage/logs bootstrap/cache
    if [ -f vendor/autoload.php ]; then
        php artisan optimize:clear > /dev/null
    else
        log "AVISO: falta vendor/. Ejecuta 'make setup' (instala dependencias dentro del contenedor)."
    fi
    log "Entorno de desarrollo listo."
fi

exec "$@"
