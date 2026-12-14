<?php

declare(strict_types=1);

use App\Actions\Media\ValidatePostMedia;
use App\Enums\MediaStatus;
use App\Enums\Network;
use App\Enums\PostType;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\SocialAccount;

/**
 * @param  list<MediaAsset|Illuminate\Database\Eloquent\Factories\Factory<MediaAsset>>  $media
 * @return list<string>
 */
function mediaIssues(Network $network, PostType $type, array $media): array
{
    $account = SocialAccount::factory()->create(['network' => $network]);
    $post = Post::factory()->forAccount($account)->withMedia(...$media)->create(['type' => $type]);

    return resolve(ValidatePostMedia::class)->handle($post->refresh());
}

it('sin cuenta no hay red contra qué validar', function (): void {
    $post = Post::factory()->create();

    expect(resolve(ValidatePostMedia::class)->handle($post))->toBe([]);
});

it('acepta lo que cada red admite', function (Network $network, PostType $type, array $media): void {
    expect(mediaIssues($network, $type, $media))->toBe([]);
})->with([
    'foto 4:5 en Instagram' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 1080, 'height' => 1350])]],
    'foto 1,91:1 en Instagram' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 1910, 'height' => 1000])]],
    'carrusel mixto en Instagram' => fn (): array => [Network::Instagram, PostType::Carousel, [MediaAsset::factory(), MediaAsset::factory()->video(20)->state(['width' => 1080, 'height' => 1080])]],
    'reel en Instagram' => fn (): array => [Network::Instagram, PostType::Reel, [MediaAsset::factory()->video(60)]],
    'historia con foto en Instagram' => fn (): array => [Network::Instagram, PostType::Story, [MediaAsset::factory()->state(['width' => 1080, 'height' => 1920])]],
    'solo texto en Facebook' => fn (): array => [Network::Facebook, PostType::Feed, []],
    'varias fotos y un GIF en Facebook' => fn (): array => [Network::Facebook, PostType::Feed, [MediaAsset::factory(), MediaAsset::factory()->gif()]],
    'reel en Facebook' => fn (): array => [Network::Facebook, PostType::Reel, [MediaAsset::factory()->video(45)]],
]);

it('explica lo que la red no admite', function (Network $network, PostType $type, array $media, string $issue): void {
    expect(mediaIssues($network, $type, $media))->toContain($issue);
})->with([
    'sin archivo' => fn (): array => [Network::Instagram, PostType::Feed, [], 'Instagram (publicación) necesita un archivo.'],
    'carrusel de uno' => fn (): array => [Network::Instagram, PostType::Carousel, [MediaAsset::factory()], 'Instagram (carrusel) necesita al menos 2 archivos.'],
    'dos en un reel' => fn (): array => [Network::Instagram, PostType::Reel, [MediaAsset::factory()->video(), MediaAsset::factory()->video()], 'Instagram (reel) admite un solo archivo.'],
    'carrusel de once' => fn (): array => [Network::Facebook, PostType::Carousel, array_fill(0, 11, MediaAsset::factory()), 'Facebook (carrusel) admite hasta 10 archivos.'],
    'GIF en Instagram' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->gif()->state(['original_name' => 'baile.gif'])], 'Instagram (publicación) no admite gif: «baile.gif».'],
    'video con fotos en Facebook' => fn (): array => [Network::Facebook, PostType::Feed, [MediaAsset::factory(), MediaAsset::factory()->video()], 'En Facebook (publicación) un video va solo, sin otros archivos.'],
    'foto pesada' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['original_name' => 'grande.jpg', 'size_bytes' => 9 * 1024 * 1024])], '«grande.jpg» pesa más de 8 MB, el máximo de Instagram (publicación).'],
    'video pesado' => fn (): array => [Network::Instagram, PostType::Story, [MediaAsset::factory()->video()->state(['original_name' => 'v.mp4', 'size_bytes' => 101 * 1024 * 1024])], '«v.mp4» pesa más de 100 MB, el máximo de Instagram (historia).'],
    'foto angosta' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['original_name' => 'mini.jpg', 'width' => 300, 'height' => 300])], '«mini.jpg» mide 300 px de ancho; Instagram (publicación) pide al menos 320 px.'],
    'foto vertical de más' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['original_name' => 'alta.jpg', 'width' => 1080, 'height' => 1920])], '«alta.jpg» tiene una proporción de 0,56:1; Instagram (publicación) admite de 0,8:1 a 1,91:1.'],
    'reel horizontal en Facebook' => fn (): array => [Network::Facebook, PostType::Reel, [MediaAsset::factory()->video()->state(['original_name' => 'h.mp4', 'width' => 1920, 'height' => 1080])], '«h.mp4» tiene una proporción de 1,78:1; Facebook (reel) admite de 0,5:1 a 0,6:1.'],
    'reel corto' => fn (): array => [Network::Instagram, PostType::Reel, [MediaAsset::factory()->video()->state(['original_name' => 'c.mp4', 'duration_ms' => 2500])], '«c.mp4» dura 2,5 s; Instagram (reel) admite de 3 a 900 s.'],
    'reel largo en Facebook' => fn (): array => [Network::Facebook, PostType::Reel, [MediaAsset::factory()->video(91)->state(['original_name' => 'l.mp4'])], '«l.mp4» dura 91 s; Facebook (reel) admite de 3 a 90 s.'],
    'pocos cuadros por segundo' => fn (): array => [Network::Instagram, PostType::Reel, [MediaAsset::factory()->video()->state(['original_name' => 'f.mp4', 'frame_rate' => 15.0])], '«f.mp4» va a 15 cuadros por segundo; Instagram (reel) admite de 23 a 60.'],
    'aún procesando' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->processing()->state(['original_name' => 'p.jpg'])], '«p.jpg» aún no está listo (procesando).'],
    'con error' => fn (): array => [Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['original_name' => 'e.jpg', 'status' => MediaStatus::Failed])], '«e.jpg» aún no está listo (con error).'],
]);

it('acepta los bordes exactos de proporción y duración', function (): void {
    expect(mediaIssues(Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 800, 'height' => 1000])]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 1910, 'height' => 1000])]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 320, 'height' => 320])]))->toBe([])
        // Se compara con dos decimales: 1,914 es 1,91 y 0,796 es 0,8.
        ->and(mediaIssues(Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 1914, 'height' => 1000])]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['width' => 796, 'height' => 1000])]))->toBe([])
        ->and(mediaIssues(Network::Facebook, PostType::Feed, [MediaAsset::factory()->video()]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Feed, [MediaAsset::factory()->state(['size_bytes' => 8 * 1024 * 1024])]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Carousel, array_fill(0, 10, MediaAsset::factory())))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Reel, [MediaAsset::factory()->video()->state(['frame_rate' => 23.0])]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Reel, [MediaAsset::factory()->video(3)]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Reel, [MediaAsset::factory()->video(900)]))->toBe([])
        ->and(mediaIssues(Network::Instagram, PostType::Reel, [MediaAsset::factory()->video()->state(['frame_rate' => 60.0])]))->toBe([]);
});

it('rechaza lo que pasa el borde por poco', function (array $state, PostType $type, string $issue): void {
    $factory = $type === PostType::Reel ? MediaAsset::factory()->video() : MediaAsset::factory();

    expect(mediaIssues(Network::Instagram, $type, [$factory->state(['original_name' => 'x', ...$state])]))->toBe([$issue]);
})->with([
    'un byte de más' => [['size_bytes' => 8 * 1024 * 1024 + 1], PostType::Feed, '«x» pesa más de 8 MB, el máximo de Instagram (publicación).'],
    'un píxel de menos' => [['width' => 319, 'height' => 319], PostType::Feed, '«x» mide 319 px de ancho; Instagram (publicación) pide al menos 320 px.'],
    'apenas bajo 4:5' => [['width' => 790, 'height' => 1000], PostType::Feed, '«x» tiene una proporción de 0,79:1; Instagram (publicación) admite de 0,8:1 a 1,91:1.'],
    'apenas sobre 1,91:1' => [['width' => 1920, 'height' => 1000], PostType::Feed, '«x» tiene una proporción de 1,92:1; Instagram (publicación) admite de 0,8:1 a 1,91:1.'],
    'un segundo de más' => [['duration_ms' => 901_000], PostType::Reel, '«x» dura 901 s; Instagram (reel) admite de 3 a 900 s.'],
    'más de mil segundos' => [['duration_ms' => 1_234_500], PostType::Reel, '«x» dura 1234,5 s; Instagram (reel) admite de 3 a 900 s.'],
    'video sin duración' => [['duration_ms' => null], PostType::Reel, '«x» dura 0 s; Instagram (reel) admite de 3 a 900 s.'],
    'demasiados cuadros' => [['frame_rate' => 60.5], PostType::Reel, '«x» va a 60,5 cuadros por segundo; Instagram (reel) admite de 23 a 60.'],
]);

it('un archivo listo pero sin tipo conocido no pasa', function (): void {
    expect(mediaIssues(Network::Facebook, PostType::Feed, [MediaAsset::factory()->state(['original_name' => 'raro', 'kind' => null])]))
        ->toBe(['«raro» aún no está listo (listo).']);
});

it('un video sin cuadros por segundo conocidos no se rechaza por eso', function (): void {
    expect(mediaIssues(Network::Instagram, PostType::Reel, [MediaAsset::factory()->video()->state(['frame_rate' => null])]))->toBe([]);
});

it('reúne todos los problemas de un mismo archivo', function (): void {
    $issues = mediaIssues(Network::Instagram, PostType::Reel, [MediaAsset::factory()->video(1)->state(['size_bytes' => 400 * 1024 * 1024, 'frame_rate' => 120.0])]);

    expect($issues)->toHaveCount(3);
});
