<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Facades\Config;

/** Modalidad del producto: un solo código para todas. */
enum Edition: string
{
    /** Varias marcas en mi servidor. */
    case Agency = 'agency';

    /** Una sola marca (alojada o autoalojada). */
    case Personal = 'personal';

    public static function current(): self
    {
        return self::from(Config::string('social.edition'));
    }

    public function allowsManyBrands(): bool
    {
        return $this === self::Agency;
    }
}
