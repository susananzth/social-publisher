<?php

declare(strict_types=1);

namespace App\Enums;

enum MediaStatus: string
{
    /** Subido; falta leer sus datos, convertirlo si hace falta y crear la miniatura. */
    case Processing = 'processing';

    case Ready = 'ready';

    /** No se pudo leer o convertir: el motivo queda en `error`. */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Processing => 'Procesando',
            self::Ready => 'Listo',
            self::Failed => 'Con error',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Processing => 'warning',
            self::Ready => 'success',
            self::Failed => 'danger',
        };
    }
}
