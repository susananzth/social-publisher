<?php

declare(strict_types=1);

namespace App\Enums;

enum MediaKind: string
{
    case Image = 'image';
    case Gif = 'gif';
    case Video = 'video';

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Imagen',
            self::Gif => 'GIF',
            self::Video => 'Video',
        };
    }
}
