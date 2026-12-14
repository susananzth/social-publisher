<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Enums\Network;
use App\Enums\PostType;

/**
 * Límites del texto de cada red y tipo de publicación.
 *
 * Instagram: documentación de Content Publishing (2 200 caracteres, 30 hashtags).
 * Facebook: [VERIFICAR] 63 206 caracteres. Las historias no llevan texto por API.
 * Se confirman con los conectores reales (paso 1.8).
 */
final class TextRequirements
{
    public function for(Network $network, PostType $type): TextRule
    {
        if ($type === PostType::Story) {
            return new TextRule(allowed: false);
        }

        return match ($network) {
            Network::Instagram => new TextRule(maxCharacters: 2200, maxHashtags: 30),
            Network::Facebook => new TextRule(maxCharacters: 63206),
        };
    }
}
