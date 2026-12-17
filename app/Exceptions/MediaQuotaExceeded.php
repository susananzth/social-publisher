<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;
use Illuminate\Support\Number;

/** La subida no cabe en la cuota de medios de la marca. */
final class MediaQuotaExceeded extends DomainException
{
    public static function for(int $quotaBytes, int $usedBytes): self
    {
        return new self(sprintf(
            'No hay espacio: la marca usa %s de %s. Borra archivos que ya no necesites y vuelve a subir.',
            Number::fileSize($usedBytes, precision: 1),
            Number::fileSize($quotaBytes, precision: 1),
        ));
    }
}
