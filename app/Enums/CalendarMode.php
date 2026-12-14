<?php

declare(strict_types=1);

namespace App\Enums;

enum CalendarMode: string
{
    case Month = 'month';
    case Week = 'week';

    public function label(): string
    {
        return match ($this) {
            self::Month => 'Mes',
            self::Week => 'Semana',
        };
    }
}
