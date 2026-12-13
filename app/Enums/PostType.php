<?php

declare(strict_types=1);

namespace App\Enums;

enum PostType: string
{
    case Feed = 'feed';
    case Carousel = 'carousel';
    case Reel = 'reel';
    case Story = 'story';

    public function label(): string
    {
        return match ($this) {
            self::Feed => 'Publicación',
            self::Carousel => 'Carrusel',
            self::Reel => 'Reel',
            self::Story => 'Historia',
        };
    }
}
