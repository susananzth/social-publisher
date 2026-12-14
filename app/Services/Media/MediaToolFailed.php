<?php

declare(strict_types=1);

namespace App\Services\Media;

use RuntimeException;

/** ffmpeg o ffprobe no pudo leer o convertir el archivo. */
final class MediaToolFailed extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self('No se pudo leer el archivo: no es una imagen ni un video válido.');
    }

    public static function conversion(string $output): self
    {
        return new self('No se pudo convertir el archivo: '.mb_substr(trim($output), -500));
    }
}
