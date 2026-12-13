<?php

declare(strict_types=1);

namespace App\Enums;

enum SocialAccountStatus: string
{
    case Connected = 'connected';

    /** El token venció o se revocó: hay que volver a conectar la cuenta. */
    case NeedsReconnect = 'needs_reconnect';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Conectada',
            self::NeedsReconnect => 'Hay que reconectar',
        };
    }
}
