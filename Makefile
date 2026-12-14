# =====================================================================
# Social Publisher — atajos de desarrollo (todo corre dentro de contenedores)
# Uso: make help
# =====================================================================

SHELL := /bin/bash
.DEFAULT_GOAL := help

# UID/GID del usuario del host: el contenedor dev corre con los mismos para que el
# bind mount sea escribible sin chmod 777.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

# 💡 Decisión: --env-file .env.local en TODAS las llamadas de desarrollo. El .env de la
# raíz guarda tokens de herramientas y Compose no debe leerlo.
COMPOSE_DEV := docker compose --env-file .env.local -f docker-compose.yml -f docker-compose.dev.yml
EXEC        := $(COMPOSE_DEV) exec app
RUN         := $(COMPOSE_DEV) run --rm --no-deps -e SKIP_SERVICE_WAIT=1 app
# 💡 Decisión: las pruebas usan .env.testing. Las variables del contenedor (de .env.local) le ganan
# a phpunit.xml, así que se fuerza APP_ENV=testing y Laravel carga .env.testing.
TEST_EXEC   := $(COMPOSE_DEV) exec -e APP_ENV=testing app

##@ Primeros pasos

.PHONY: setup
setup: ## Primera vez: crea .env.local, construye, instala dependencias, genera la clave y migra
	@test -f .env.local || (cp .env.example .env.local && echo "Creado .env.local desde .env.example")
	$(COMPOSE_DEV) build
	$(RUN) composer install
	$(COMPOSE_DEV) run --rm --no-deps vite npm install --no-audit --no-fund
	@# key:generate escribiría en .env (el de los tokens): se genera con --show y se guarda en .env.local.
	@grep -q '^APP_KEY=base64' .env.local || sed -i "s|^APP_KEY=.*|APP_KEY=$$($(RUN) php artisan key:generate --show 2>/dev/null | grep base64 | tr -d '\r')|" .env.local
	$(COMPOSE_DEV) up -d
	$(EXEC) php artisan migrate
	$(EXEC) php artisan media:prepare-bucket
	@echo "Listo → app http://localhost:$${DEV_APP_PORT:-8030} · correo http://localhost:$${DEV_MAILPIT_UI_PORT:-8028}"

.PHONY: bucket
bucket: ## Crea el bucket de medios en el S3 local (RustFS) con CORS y limpieza
	$(EXEC) php artisan media:prepare-bucket
	@echo "Consola del bucket → http://localhost:$${DEV_S3_CONSOLE_PORT:-9011} (usuario y clave: MEDIA_* de .env.local)"

##@ Contenedores

.PHONY: up
up: ## Levanta todo el stack de desarrollo
	$(COMPOSE_DEV) up -d

.PHONY: down
down: ## Detiene y elimina los contenedores (los volúmenes se conservan)
	$(COMPOSE_DEV) down

.PHONY: build
build: ## Reconstruye la imagen de desarrollo
	$(COMPOSE_DEV) build

.PHONY: ps
ps: ## Estado y salud de los contenedores
	$(COMPOSE_DEV) ps

.PHONY: logs
logs: ## Logs en vivo (todos, o uno: make logs s=app)
	$(COMPOSE_DEV) logs -f --tail=100 $(s)

.PHONY: stop
stop: ## Detiene un servicio: make stop s=horizon
	$(COMPOSE_DEV) stop $(s)

.PHONY: sh
sh: ## Shell dentro del contenedor app
	$(EXEC) bash

##@ Laravel

.PHONY: artisan
artisan: ## Artisan: make artisan c="route:list"
	$(EXEC) php artisan $(c)

.PHONY: composer
composer: ## Composer: make composer c="require vendor/paquete"
	$(RUN) composer $(c)

.PHONY: npm
npm: ## npm: make npm c="install paquete"
	$(COMPOSE_DEV) run --rm --no-deps vite npm $(c)

.PHONY: migrate
migrate: ## Ejecuta las migraciones pendientes
	$(EXEC) php artisan migrate

.PHONY: fresh
fresh: ## Borra la BD local, migra y siembra datos falsos (¡solo desarrollo!)
	$(EXEC) php artisan migrate:fresh --seed

.PHONY: tinker
tinker: ## Consola interactiva de Laravel
	$(EXEC) php artisan tinker

##@ Calidad (lo mismo que corre en CI)

.PHONY: test
test: ## Pruebas (Pest, en paralelo)
	$(TEST_EXEC) php artisan test --parallel

.PHONY: coverage
coverage: ## Pruebas con cobertura (mínimo 80 % global; el dominio exige 90 % en su propia prueba)
	$(TEST_EXEC) php artisan test --parallel --coverage --min=80

.PHONY: test-filter
test-filter: ## Solo las pruebas que coinciden: make test-filter f=Publisher
	$(TEST_EXEC) php artisan test --filter='$(f)'

.PHONY: lint
lint: ## Revisa el estilo (Pint) sin modificar
	$(EXEC) vendor/bin/pint --test

.PHONY: fix
fix: ## Corrige el estilo (Pint)
	$(EXEC) vendor/bin/pint

.PHONY: stan
stan: ## Análisis estático (Larastan)
	$(EXEC) vendor/bin/phpstan analyse --memory-limit=1G

.PHONY: rector
rector: ## Rector en modo revisión (no modifica)
	$(EXEC) vendor/bin/rector process --dry-run

.PHONY: mutate
mutate: ## Mutation testing (Pest) del dominio y los conectores
	$(TEST_EXEC) composer mutate

.PHONY: audit
audit: ## Auditoría de dependencias (igual que el CI)
	$(EXEC) composer audit --no-interaction --abandoned=report

.PHONY: ci
ci: quality mutate audit ## TODO lo que corre el CI: correrlo ANTES de abrir o actualizar un PR

.PHONY: quality
quality: lint stan rector coverage ## Todo lo anterior, en el orden de CI

##@ Ayuda

.PHONY: help
help: ## Muestra esta ayuda
	@awk 'BEGIN {FS = ":.*##"; printf "\nUso: make \033[36m<objetivo>\033[0m\n"} \
		/^[a-zA-Z_-]+:.*?##/ { printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2 } \
		/^##@/ { printf "\n\033[1m%s\033[0m\n", substr($$0, 5) }' $(MAKEFILE_LIST)
