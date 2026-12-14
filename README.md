# Social Publisher

Aplicación para planificar, programar y publicar contenido en redes sociales (Facebook e Instagram primero).

## Stack

- Laravel 13 + Filament 5 (Livewire), Octane sobre FrankenPHP
- PostgreSQL 18, Redis 8 (colas y caché por separado), Horizon
- Medios en un bucket S3 (RustFS en desarrollo, Cloudflare R2 en producción) y ffmpeg para leerlos y convertirlos
- Todo corre en contenedores (Docker Compose)

## Desarrollo

Requisitos: Docker con Compose y `make`.

```bash
make setup   # primera vez: crea .env.local, construye, instala dependencias, migra y crea el bucket
make up      # levanta el stack
make help    # todos los comandos
```

- App: http://localhost:8030
- Correo capturado (Mailpit): http://localhost:8028
- Bucket de medios (consola de RustFS): http://localhost:9011, con `MEDIA_ACCESS_KEY_ID` y `MEDIA_SECRET_ACCESS_KEY` de `.env.local`. Si ya tenías el entorno, copia las variables `MEDIA_*` de `.env.example` y corre `make bucket`.
- Salud: `/up` (proceso vivo) y `/health` (base de datos, Redis, cola, programador, disco)

Compose lee `.env.local`, nunca `.env`.

## Calidad

```bash
make ci      # lo mismo que corre el CI: estilo, Larastan, Rector, pruebas con cobertura, mutación y auditoría
make test    # solo las pruebas
```

## Licencia

[GNU Affero General Public License v3.0 o posterior](LICENSE) (AGPL-3.0-or-later). Si modificas el código y lo ofreces como servicio en red, debes publicar tus cambios bajo la misma licencia.
