<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\Network;
use RuntimeException;

final class PublisherNotFound extends RuntimeException
{
    public static function for(Network $network): self
    {
        return new self(sprintf('No hay un conector registrado para %s.', $network->label()));
    }
}
