<?php

declare(strict_types=1);

use App\Enums\Network;
use App\Enums\PostType;
use App\Enums\PublishMode;
use App\Enums\PublishOutcome;
use App\Exceptions\PublisherNotFound;
use App\Models\Post;
use App\Services\Publishing\Capabilities;
use App\Services\Publishing\Connectors\FakePublisher;
use App\Services\Publishing\PublisherRegistry;

it('el registro de la app tiene un conector para cada red', function (): void {
    $registry = resolve(PublisherRegistry::class);

    foreach (Network::cases() as $network) {
        expect($registry->for($network)->network())->toBe($network);
    }
});

it('avisa si una red no tiene conector', function (): void {
    expect(fn (): App\Services\Publishing\Publisher => new PublisherRegistry([new FakePublisher(Network::Facebook)])->for(Network::Instagram))
        ->toThrow(PublisherNotFound::class, 'No hay un conector registrado para Instagram.');
});

it('las capacidades dicen cómo se publica cada tipo', function (): void {
    $capabilities = new Capabilities(automatic: [PostType::Feed], assisted: [PostType::Story]);

    expect($capabilities->modeFor(PostType::Feed))->toBe(PublishMode::Automatic)
        ->and($capabilities->modeFor(PostType::Story))->toBe(PublishMode::Assisted)
        ->and($capabilities->modeFor(PostType::Reel))->toBe(PublishMode::Unsupported);
});

it('el conector falso publica todo en automático por defecto', function (): void {
    $capabilities = new FakePublisher(Network::Facebook)->capabilities();

    foreach (PostType::cases() as $type) {
        expect($capabilities->modeFor($type))->toBe(PublishMode::Automatic);
    }
});

it('el conector falso es idempotente por clave y consulta el estado', function (): void {
    $fake = new FakePublisher(Network::Facebook);
    $first = Post::factory()->make(['idempotency_key' => 'clave-1']);
    $second = Post::factory()->make(['idempotency_key' => 'clave-2']);

    expect($fake->status($first)->outcome)->toBe(PublishOutcome::Failed);

    $a = $fake->publish($first);
    $again = $fake->publish($first);
    $b = $fake->publish($second);

    expect($a->externalId)->toBe('fake-facebook-1')
        ->and($again->externalId)->toBe('fake-facebook-1')
        ->and($b->externalId)->toBe('fake-facebook-2')
        ->and($fake->publishedCount())->toBe(2)
        ->and($fake->status($first)->externalId)->toBe('fake-facebook-1');
});

it('el resultado forzado se usa una sola vez', function (): void {
    $fake = new FakePublisher(Network::Facebook);
    $post = Post::factory()->make(['idempotency_key' => 'clave']);

    $fake->failNext('falla');

    expect($fake->publish($post)->outcome)->toBe(PublishOutcome::Failed)
        ->and($fake->publish($post)->outcome)->toBe(PublishOutcome::Published);
});

it('valida el largo del texto en el límite exacto', function (): void {
    $fake = new FakePublisher(Network::Instagram);

    expect($fake->validate(Post::factory()->make(['caption' => str_repeat('ñ', FakePublisher::MAX_CAPTION_LENGTH)])))->toBe([])
        ->and($fake->validate(Post::factory()->make(['caption' => null])))->toBe([]);
});
