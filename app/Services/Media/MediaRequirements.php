<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaKind;
use App\Enums\Network;
use App\Enums\PostType;

/**
 * Requisitos de archivos de cada red y tipo de publicación.
 *
 * Instagram: documentación de Content Publishing (dic 2026). Facebook: los valores marcados con
 * [VERIFICAR] salen de guías de terceros; se confirman con los conectores reales (paso 1.8).
 * Las imágenes llegan siempre en JPEG o GIF y los videos en MP4 (ProcessMediaAsset las convierte).
 */
final class MediaRequirements
{
    public function for(Network $network, PostType $type): MediaRule
    {
        return match ($network) {
            Network::Instagram => $this->instagram($type),
            Network::Facebook => $this->facebook($type),
        };
    }

    private function instagram(PostType $type): MediaRule
    {
        $feedRatio = [4 / 5, 1.91];
        $fps = [23.0, 60.0];

        return match ($type) {
            // El video en el feed de Instagram ahora se publica como reel.
            PostType::Feed => new MediaRule(kinds: [MediaKind::Image], minWidth: 320, imageRatio: $feedRatio),
            // [VERIFICAR] duración del video dentro de un carrusel.
            PostType::Carousel => new MediaRule(kinds: [MediaKind::Image, MediaKind::Video], minItems: 2, maxItems: 10, videoMaxMb: 300, minWidth: 320, imageRatio: $feedRatio, videoSeconds: [3, 60], frameRate: $fps),
            PostType::Reel => new MediaRule(kinds: [MediaKind::Video], videoMaxMb: 300, videoRatio: [0.01, 10.0], videoSeconds: [3, 900], frameRate: $fps),
            // [VERIFICAR] duración máxima de la historia en video.
            PostType::Story => new MediaRule(kinds: [MediaKind::Image, MediaKind::Video], videoSeconds: [3, 60], frameRate: $fps),
        };
    }

    private function facebook(PostType $type): MediaRule
    {
        // [VERIFICAR] tamaños máximos de foto (10 MB) y video, y duración de reels e historias.
        return match ($type) {
            PostType::Feed => new MediaRule(kinds: [MediaKind::Image, MediaKind::Gif, MediaKind::Video], minItems: 0, maxItems: 10, imageMaxMb: 10, videoMaxMb: 1024, videoAlone: true),
            PostType::Carousel => new MediaRule(kinds: [MediaKind::Image], minItems: 2, maxItems: 10, imageMaxMb: 10),
            PostType::Reel => new MediaRule(kinds: [MediaKind::Video], videoMaxMb: 1024, minWidth: 540, videoRatio: [0.5, 0.6], videoSeconds: [3, 90]),
            PostType::Story => new MediaRule(kinds: [MediaKind::Image, MediaKind::Video], imageMaxMb: 10, videoMaxMb: 1024, videoSeconds: [3, 60]),
        };
    }
}
