<?php

declare(strict_types=1);

use App\Actions\Posts\TransitionPost;
use App\Enums\PostStatus;
use App\Exceptions\InvalidPostTransition;
use App\Models\MediaAsset;
use App\Models\Post;

it('mueve la publicación a un estado permitido y lo guarda', function (): void {
    $post = Post::factory()->create();

    resolve(TransitionPost::class)->handle($post, PostStatus::InReview);

    expect($post->refresh()->status)->toBe(PostStatus::InReview);
});

it('rechaza una transición que no existe', function (): void {
    $post = Post::factory()->create();

    expect(fn () => resolve(TransitionPost::class)->handle($post, PostStatus::Published))
        ->toThrow(InvalidPostTransition::class, 'Una publicación borrador no puede pasar a publicada.');

    expect($post->refresh()->status)->toBe(PostStatus::Draft);
});

it('no programa sin cuenta', function (): void {
    $post = Post::factory()->inStatus(PostStatus::Approved)->create(['scheduled_at' => now()->addDay()]);

    expect(fn () => resolve(TransitionPost::class)->handle($post, PostStatus::Scheduled))
        ->toThrow(InvalidPostTransition::class, 'Elige la cuenta');
});

it('no programa sin fecha', function (): void {
    $post = Post::factory()->forAccount()->inStatus(PostStatus::Approved)->create();

    expect(fn () => resolve(TransitionPost::class)->handle($post, PostStatus::Scheduled))
        ->toThrow(InvalidPostTransition::class, 'Elige la fecha');
});

it('programa cuando tiene cuenta, fecha y archivos válidos', function (): void {
    $post = Post::factory()->forAccount()->withMedia(MediaAsset::factory())->inStatus(PostStatus::Approved)->create(['scheduled_at' => now()->addDay()]);

    resolve(TransitionPost::class)->handle($post, PostStatus::Scheduled);

    expect($post->refresh()->status)->toBe(PostStatus::Scheduled);
});

it('al volver a borrador limpia el último error', function (): void {
    $post = Post::factory()->forAccount()->inStatus(PostStatus::Failed)->create();
    $post->forceFill(['last_error' => 'Token vencido'])->save();

    resolve(TransitionPost::class)->handle($post, PostStatus::Draft);

    expect($post->refresh()->last_error)->toBeNull();
});

it('al reprogramar una fallida conserva el último error', function (): void {
    $post = Post::factory()->forAccount()->withMedia(MediaAsset::factory())->inStatus(PostStatus::Failed)->create(['scheduled_at' => now()->addHour()]);
    $post->forceFill(['last_error' => 'Límite de la red'])->save();

    resolve(TransitionPost::class)->handle($post, PostStatus::Scheduled);

    expect($post->refresh())
        ->status->toBe(PostStatus::Scheduled)
        ->last_error->toBe('Límite de la red');
});

it('no programa si los archivos no cumplen lo que pide la red', function (): void {
    // Instagram no publica una foto sola sin archivo.
    $post = Post::factory()->forAccount()->inStatus(PostStatus::Approved)->create(['scheduled_at' => now()->addDay()]);

    expect(fn () => resolve(TransitionPost::class)->handle($post, PostStatus::Scheduled))
        ->toThrow(InvalidPostTransition::class, 'Revisa los archivos antes de programarla: Instagram (publicación) necesita un archivo.');

    expect($post->refresh()->status)->toBe(PostStatus::Approved);
});
