<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\PostStatus;
use DomainException;

/** No se puede mover la publicación a otra fecha. */
final class CannotReschedulePost extends DomainException
{
    public static function status(PostStatus $status): self
    {
        return new self(sprintf('Una publicación %s no se puede mover de fecha.', mb_strtolower($status->label())));
    }

    public static function inThePast(): self
    {
        return new self('Esa hora ya pasó: elige un día y hora que no hayan pasado.');
    }

    public static function invalidHour(): self
    {
        return new self('Esa hora no existe: elige una entre las 00 y las 23.');
    }
}
