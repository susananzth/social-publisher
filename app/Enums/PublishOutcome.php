<?php

declare(strict_types=1);

namespace App\Enums;

/** Resultado de un intento de publicación en la red. */
enum PublishOutcome: string
{
    case Published = 'published';
    case Failed = 'failed';
    case NeedsManualAction = 'needs_manual_action';
}
