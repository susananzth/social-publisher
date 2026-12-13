<?php

declare(strict_types=1);

namespace App\Enums;

/** Redes con conector. Se suman una a una (ver el plan). */
enum Network: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';

    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
        };
    }
}
