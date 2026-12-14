<?php

declare(strict_types=1);

use App\Enums\Network;
use App\Enums\PostType;
use App\Models\MediaAsset;
use App\Services\Publishing\PostPreview;

function previewFor(Network $network, PostType $type, string $caption, MediaAsset ...$media): PostPreview
{
    return PostPreview::make($network, 'Mi marca', 'mimarca', $type, $caption, array_values($media));
}

it('corta el texto donde la red pone "más…"', function (): void {
    $short = previewFor(Network::Instagram, PostType::Feed, 'Hola', MediaAsset::factory()->make());
    $long = previewFor(Network::Instagram, PostType::Feed, str_repeat('a ', 100), MediaAsset::factory()->make());
    $facebook = previewFor(Network::Facebook, PostType::Feed, str_repeat('a ', 100), MediaAsset::factory()->make());

    expect($short->isCaptionCut())->toBeFalse()
        ->and($long->isCaptionCut())->toBeTrue()
        ->and(mb_strlen($long->visibleCaption()))->toBeLessThanOrEqual(125)
        ->and($long->notes())->toContain('La red mostrará "más…" y ocultará el resto del texto.')
        ->and($facebook->isCaptionCut())->toBeFalse();
});

it('historias y reels se ven verticales; el feed de Instagram se limita a 4:5 – 1,91:1', function (): void {
    $square = MediaAsset::factory()->make();
    $tall = MediaAsset::factory()->make(['width' => 1000, 'height' => 3000]);
    $wide = MediaAsset::factory()->make(['width' => 4000, 'height' => 1000]);

    expect(previewFor(Network::Instagram, PostType::Story, '', $square)->frameRatio())->toBe(9 / 16)
        ->and(previewFor(Network::Instagram, PostType::Reel, '', $square)->frameRatio())->toBe(9 / 16)
        ->and(previewFor(Network::Instagram, PostType::Feed, '', $square)->frameRatio())->toBe(1.0)
        ->and(previewFor(Network::Instagram, PostType::Feed, '', $tall)->frameRatio())->toBe(4 / 5)
        ->and(previewFor(Network::Instagram, PostType::Feed, '', $wide)->frameRatio())->toBe(1.91)
        ->and(previewFor(Network::Facebook, PostType::Feed, '', $wide)->frameRatio())->toBe(2.0)
        ->and(previewFor(Network::Instagram, PostType::Feed, '', $tall)->notes())->toContain('La red recortará el primer archivo para ajustarlo al marco.');
});

it('avisa de lo que falta o sobra', function (): void {
    $vertical = MediaAsset::factory()->make(['width' => 1080, 'height' => 1920]);

    expect(previewFor(Network::Instagram, PostType::Feed, 'Hola')->notes())->toBe(['Aún no hay archivos.'])
        ->and(previewFor(Network::Instagram, PostType::Feed, 'Hola')->frameRatio())->toBe(1.0)
        ->and(previewFor(Network::Instagram, PostType::Story, 'Hola', $vertical)->notes())->toBe(['Las historias no llevan texto.'])
        ->and(previewFor(Network::Instagram, PostType::Story, 'Hola', $vertical)->showsCaption())->toBeFalse()
        ->and(previewFor(Network::Instagram, PostType::Carousel, '', MediaAsset::factory()->make(), MediaAsset::factory()->make())->isCarousel())->toBeTrue();
});
