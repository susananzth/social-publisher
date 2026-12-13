<?php

declare(strict_types=1);

namespace App\Services\Publishing\Connectors;

use App\Enums\Network;
use App\Enums\PostType;
use App\Models\Post;
use App\Services\Publishing\Capabilities;
use App\Services\Publishing\Publisher;
use App\Services\Publishing\PublishResult;

/**
 * Conector falso para desarrollo y pruebas: no llama a ninguna red.
 *
 * Simula una red idempotente (la misma clave devuelve la misma publicación) y permite
 * forzar el próximo resultado con failNext() o requireManualNext().
 */
final class FakePublisher implements Publisher
{
    /** Igual que el límite de texto de Instagram. */
    public const int MAX_CAPTION_LENGTH = 2200;

    /** @var array<string, string> clave de idempotencia → ID externo */
    private array $published = [];

    private ?PublishResult $next = null;

    public function __construct(
        private readonly Network $network,
        private readonly Capabilities $capabilities = new Capabilities(
            automatic: [PostType::Feed, PostType::Carousel, PostType::Reel, PostType::Story],
        ),
    ) {}

    public function network(): Network
    {
        return $this->network;
    }

    public function capabilities(): Capabilities
    {
        return $this->capabilities;
    }

    public function validate(Post $post): array
    {
        $issues = [];

        if (mb_strlen((string) $post->caption) > self::MAX_CAPTION_LENGTH) {
            $issues[] = sprintf('El texto supera los %d caracteres.', self::MAX_CAPTION_LENGTH);
        }

        return $issues;
    }

    public function publish(Post $post): PublishResult
    {
        if ($this->next instanceof PublishResult) {
            $result = $this->next;
            $this->next = null;

            return $result;
        }

        $externalId = $this->published[$post->idempotency_key] ??= sprintf('fake-%s-%d', $this->network->value, count($this->published) + 1);

        return PublishResult::published($externalId, sprintf('https://example.test/%s/%s', $this->network->value, $externalId));
    }

    public function status(Post $post): PublishResult
    {
        $externalId = $this->published[$post->idempotency_key] ?? null;

        return $externalId === null
            ? PublishResult::failed('La publicación no existe en la red.')
            : PublishResult::published($externalId);
    }

    public function failNext(string $message, bool $retryable = false): void
    {
        $this->next = PublishResult::failed($message, $retryable);
    }

    public function requireManualNext(string $reason): void
    {
        $this->next = PublishResult::needsManualAction($reason);
    }

    /** Cuántas publicaciones distintas recibió la red simulada. */
    public function publishedCount(): int
    {
        return count($this->published);
    }
}
