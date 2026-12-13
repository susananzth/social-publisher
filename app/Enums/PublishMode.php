<?php

declare(strict_types=1);

namespace App\Enums;

/** Cómo se publica un tipo de contenido en una red. */
enum PublishMode: string
{
    /** La API lo publica sola. */
    case Automatic = 'automatic';

    /** No hay API: se avisa a la hora programada para publicarlo a mano. */
    case Assisted = 'assisted';

    /** La red no admite ese tipo. */
    case Unsupported = 'unsupported';
}
