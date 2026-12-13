# Social Publisher

Aplicación para planificar, programar y publicar contenido en redes sociales (Facebook e Instagram primero).

## Stack

- Laravel 13 + Filament 5 (Livewire), Octane sobre FrankenPHP
- PostgreSQL 18, Redis 8 (colas y caché por separado), Horizon
- Todo corre en contenedores (Docker Compose)

## Desarrollo

Requisitos: Docker con Compose y `make`.

```bash
make setup   # primera vez: crea .env.local, construye, instala dependencias y migra
make up      # levanta el stack
make help    # todos los comandos
```

- App: http://localhost:8030
- Correo capturado (Mailpit): http://localhost:8028
- Salud: `/up` (proceso vivo) y `/health` (base de datos, Redis, cola, programador, disco)

Compose lee `.env.local`, nunca `.env`.

## Calidad

```bash
make ci      # lo mismo que corre el CI: estilo, Larastan, Rector, pruebas con cobertura, mutación y auditoría
make test    # solo las pruebas
```

## Licencia

Propietaria. Todos los derechos reservados.
