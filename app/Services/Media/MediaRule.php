<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaKind;

/** Qué archivos admite una red para un tipo de publicación. */
final readonly class MediaRule
{
    /**
     * @param  list<MediaKind>  $kinds  Tipos de archivo admitidos.
     * @param  array{float, float}|null  $imageRatio  Proporción ancho/alto mínima y máxima de las imágenes.
     * @param  array{float, float}|null  $videoRatio  Ídem para los videos.
     * @param  array{int, int}|null  $videoSeconds  Duración mínima y máxima de los videos.
     * @param  array{float, float}|null  $frameRate  Cuadros por segundo mínimos y máximos.
     */
    public function __construct(
        public array $kinds,
        public int $minItems = 1,
        public int $maxItems = 1,
        public int $imageMaxMb = 8,
        public int $videoMaxMb = 100,
        public int $minWidth = 0,
        public ?array $imageRatio = null,
        public ?array $videoRatio = null,
        public ?array $videoSeconds = null,
        public ?array $frameRate = null,
        public bool $videoAlone = false,
    ) {}

    public function allows(MediaKind $kind): bool
    {
        return in_array($kind, $this->kinds, true);
    }
}
