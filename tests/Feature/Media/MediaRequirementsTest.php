<?php

declare(strict_types=1);

use App\Enums\MediaKind;
use App\Enums\Network;
use App\Enums\PostType;
use App\Services\Media\MediaRequirements;
use App\Services\Media\MediaRule;

/*
 * El catálogo completo, valor por valor: un cambio en un límite de una red tiene que ser a propósito.
 */

it('define los requisitos de cada red y tipo', function (Network $network, PostType $type, MediaRule $expected): void {
    expect(resolve(MediaRequirements::class)->for($network, $type))->toEqual($expected);
})->with([
    'Instagram publicación' => [Network::Instagram, PostType::Feed, new MediaRule(kinds: [MediaKind::Image], minWidth: 320, imageRatio: [4 / 5, 1.91])],
    'Instagram carrusel' => [Network::Instagram, PostType::Carousel, new MediaRule(kinds: [MediaKind::Image, MediaKind::Video], minItems: 2, maxItems: 10, videoMaxMb: 300, minWidth: 320, imageRatio: [4 / 5, 1.91], videoSeconds: [3, 60], frameRate: [23.0, 60.0])],
    'Instagram reel' => [Network::Instagram, PostType::Reel, new MediaRule(kinds: [MediaKind::Video], videoMaxMb: 300, videoRatio: [0.01, 10.0], videoSeconds: [3, 900], frameRate: [23.0, 60.0])],
    'Instagram historia' => [Network::Instagram, PostType::Story, new MediaRule(kinds: [MediaKind::Image, MediaKind::Video], videoSeconds: [3, 60], frameRate: [23.0, 60.0])],
    'Facebook publicación' => [Network::Facebook, PostType::Feed, new MediaRule(kinds: [MediaKind::Image, MediaKind::Gif, MediaKind::Video], minItems: 0, maxItems: 10, imageMaxMb: 10, videoMaxMb: 1024, videoAlone: true)],
    'Facebook carrusel' => [Network::Facebook, PostType::Carousel, new MediaRule(kinds: [MediaKind::Image], minItems: 2, maxItems: 10, imageMaxMb: 10)],
    'Facebook reel' => [Network::Facebook, PostType::Reel, new MediaRule(kinds: [MediaKind::Video], videoMaxMb: 1024, minWidth: 540, videoRatio: [0.5, 0.6], videoSeconds: [3, 90])],
    'Facebook historia' => [Network::Facebook, PostType::Story, new MediaRule(kinds: [MediaKind::Image, MediaKind::Video], imageMaxMb: 10, videoMaxMb: 1024, videoSeconds: [3, 60])],
]);

it('los valores por defecto de una regla', function (): void {
    expect(new MediaRule(kinds: [MediaKind::Image]))
        ->minItems->toBe(1)
        ->maxItems->toBe(1)
        ->imageMaxMb->toBe(8)
        ->videoMaxMb->toBe(100)
        ->minWidth->toBe(0)
        ->imageRatio->toBeNull()
        ->videoRatio->toBeNull()
        ->videoSeconds->toBeNull()
        ->frameRate->toBeNull()
        ->videoAlone->toBeFalse();
});
