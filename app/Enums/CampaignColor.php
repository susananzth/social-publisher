<?php

declare(strict_types=1);

namespace App\Enums;

/** Colores que se pueden dar a una campaña; el calendario pinta sus publicaciones con él. */
enum CampaignColor: string
{
    case Blue = 'blue';
    case Green = 'green';
    case Amber = 'amber';
    case Red = 'red';
    case Purple = 'purple';
    case Pink = 'pink';
    case Gray = 'gray';

    public function label(): string
    {
        return match ($this) {
            self::Blue => 'Azul',
            self::Green => 'Verde',
            self::Amber => 'Ámbar',
            self::Red => 'Rojo',
            self::Purple => 'Morado',
            self::Pink => 'Rosa',
            self::Gray => 'Gris',
        };
    }

    public function hex(): string
    {
        return match ($this) {
            self::Blue => '#3b82f6',
            self::Green => '#22c55e',
            self::Amber => '#f59e0b',
            self::Red => '#ef4444',
            self::Purple => '#a855f7',
            self::Pink => '#ec4899',
            self::Gray => '#6b7280',
        };
    }
}
