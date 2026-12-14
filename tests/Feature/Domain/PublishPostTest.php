<?php

declare(strict_types=1);

use App\Actions\Posts\PublishPost;
use App\Enums\Network;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Enums\PublishOutcome;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Publishing\Capabilities;
use App\Services\Publishing\Connectors\FakePublisher;
use App\Services\Publishing\Publisher;
use App\Services\Publishing\PublisherRegistry;
use App\Services\Publishing\PublishResult;
use Illuminate\Support\Facades\Exceptions;

function fakeInstagram(?Capabilities $capabilities = null): FakePublisher
{
    $fake = $capabilities instanceof Capabilities
        ? new FakePublisher(Network::Instagram, $capabilities)
        : new FakePublisher(Network::Instagram);

    app()->instance(PublisherRegistry::class, new PublisherRegistry([$fake]));

    return $fake;
}

it('publica una programada y guarda el resultado', function (): void {
    $fake = fakeInstagram();
    $post = Post::factory()->due()->create();

    $result = resolve(PublishPost::class)->handle($post);

    expect($result?->outcome)->toBe(PublishOutcome::Published)
        ->and($post->refresh())
        ->status->toBe(PostStatus::Published)
        ->external_id->toBe('fake-instagram-1')
        ->external_url->toBe('https://example.test/instagram/fake-instagram-1')
        ->published_at->not->toBeNull()
        ->last_error->toBeNull()
        ->and($fake->publishedCount())->toBe(1);
});

it('mientras el conector trabaja la publicación queda tomada', function (): void {
    $post = Post::factory()->due()->create();
    $seen = null;
    $spy = Mockery::mock(Publisher::class);
    $spy->allows('network')->andReturn(Network::Instagram);
    $spy->allows('capabilities')->andReturn(new Capabilities(automatic: PostType::cases()));
    $spy->allows('validate')->andReturn([]);
    $spy->allows('publish')->andReturnUsing(function (Post $sent) use (&$seen): PublishResult {
        $seen = Post::query()->findOrFail($sent->id)->status;

        return PublishResult::published('ext-1');
    });
    app()->instance(PublisherRegistry::class, new PublisherRegistry([$spy]));

    resolve(PublishPost::class)->handle($post);

    expect($seen)->toBe(PostStatus::Publishing)
        ->and($post->refresh()->status)->toBe(PostStatus::Published);
});

it('al publicar una reprogramada borra el error anterior', function (): void {
    fakeInstagram();
    $post = Post::factory()->due()->create();
    $post->forceFill(['last_error' => 'Falló la vez anterior'])->save();

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh()->last_error)->toBeNull();
});

it('publica con los datos actuales de la base, no con una copia vieja', function (): void {
    $fake = fakeInstagram();
    $stale = Post::factory()->due()->create(['caption' => 'corto']);
    Post::query()->whereKey($stale->id)->update(['caption' => str_repeat('a', FakePublisher::MAX_CAPTION_LENGTH + 1)]);

    resolve(PublishPost::class)->handle($stale);

    expect($stale->status)->toBe(PostStatus::Failed)
        ->and($fake->publishedCount())->toBe(0);
});

it('no publica dos veces la misma publicación', function (): void {
    $fake = fakeInstagram();
    $post = Post::factory()->due()->create();
    $action = resolve(PublishPost::class);

    $action->handle($post);
    $second = $action->handle(Post::query()->findOrFail($post->id));

    expect($second)->toBeNull()->and($fake->publishedCount())->toBe(1);
});

it('ignora lo que no está programado', function (PostStatus $status): void {
    $fake = fakeInstagram();
    $post = Post::factory()->forAccount()->inStatus($status)->create();

    expect(resolve(PublishPost::class)->handle($post))->toBeNull()
        ->and($post->refresh()->status)->toBe($status)
        ->and($fake->publishedCount())->toBe(0);
})->with([PostStatus::Draft, PostStatus::Approved, PostStatus::Publishing, PostStatus::Published]);

it('un fallo reintentable de la red queda programado con el mensaje', function (): void {
    fakeInstagram()->failNext('Límite diario alcanzado', retryable: true);
    $post = Post::factory()->due()->create();

    $result = resolve(PublishPost::class)->handle($post);

    expect($result?->retryable)->toBeTrue()
        ->and($post->refresh())
        ->status->toBe(PostStatus::Scheduled)
        ->last_error->toBe('Límite diario alcanzado');
});

it('pasa a acción manual cuando la red lo pide', function (): void {
    fakeInstagram()->requireManualNext('Agrega la música desde la app');
    $post = Post::factory()->due()->create();

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())
        ->status->toBe(PostStatus::ManualActionRequired)
        ->last_error->toBe('Agrega la música desde la app');
});

it('manda al modo asistido lo que la red no publica sola', function (): void {
    $fake = fakeInstagram(new Capabilities(automatic: [PostType::Feed], assisted: [PostType::Story]));
    $post = Post::factory()->due()->create(['type' => PostType::Story]);

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())
        ->status->toBe(PostStatus::ManualActionRequired)
        ->last_error->toBe('Instagram no permite publicar este tipo de contenido por la API: publícalo desde el celular.')
        ->and($fake->publishedCount())->toBe(0);
});

it('falla si la red no admite el tipo', function (): void {
    $fake = fakeInstagram(new Capabilities(automatic: [PostType::Feed]));
    $post = Post::factory()->due()->create(['type' => PostType::Reel]);

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())
        ->status->toBe(PostStatus::Failed)
        ->last_error->toBe('Instagram no admite publicaciones de tipo reel.')
        ->and($fake->publishedCount())->toBe(0);
});

it('falla sin publicar si no pasa la validación de la red', function (): void {
    $fake = fakeInstagram();
    $post = Post::factory()->due()->create(['caption' => str_repeat('a', FakePublisher::MAX_CAPTION_LENGTH + 1)]);

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())
        ->status->toBe(PostStatus::Failed)
        ->last_error->toBe('El texto supera los 2200 caracteres.')
        ->and($fake->publishedCount())->toBe(0);
});

it('falla si la cuenta ya no existe', function (): void {
    fakeInstagram();
    $post = Post::factory()->due()->create();
    SocialAccount::query()->whereKey($post->social_account_id)->delete();

    resolve(PublishPost::class)->handle($post);

    expect($post->refresh())
        ->status->toBe(PostStatus::Failed)
        ->last_error->toBe('La cuenta de la publicación ya no está conectada.');
});

it('registra el error inesperado del conector y deja la publicación esperando el reintento', function (): void {
    Exceptions::fake();
    $broken = Mockery::mock(Publisher::class);
    $broken->allows('network')->andReturn(Network::Instagram);
    $broken->allows('capabilities')->andReturn(new Capabilities(automatic: PostType::cases()));
    $broken->allows('validate')->andReturn([]);
    $broken->allows('publish')->andThrow(new RuntimeException('Se cayó la red'));
    app()->instance(PublisherRegistry::class, new PublisherRegistry([$broken]));
    $post = Post::factory()->due()->create();

    $result = resolve(PublishPost::class)->handle($post);

    Exceptions::assertReported(RuntimeException::class);
    expect($result)->toEqual(PublishResult::failed('Error inesperado al publicar. Se registró para revisarlo.', retryable: true))
        ->and($post->refresh()->status)->toBe(PostStatus::Scheduled);
});
