<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Enums\PublishOutcome;

/** Respuesta de un conector a un intento de publicación o a una consulta de estado. */
final readonly class PublishResult
{
    private function __construct(
        public PublishOutcome $outcome,
        public ?string $externalId = null,
        public ?string $url = null,
        public ?string $message = null,
        public bool $retryable = false,
    ) {}

    public static function published(string $externalId, ?string $url = null): self
    {
        return new self(PublishOutcome::Published, externalId: $externalId, url: $url);
    }

    /** @param  bool  $retryable  true si vale la pena reintentar (límite de la red, caída temporal). */
    public static function failed(string $message, bool $retryable = false): self
    {
        return new self(PublishOutcome::Failed, message: $message, retryable: $retryable);
    }

    public static function needsManualAction(string $reason): self
    {
        return new self(PublishOutcome::NeedsManualAction, message: $reason);
    }
}
