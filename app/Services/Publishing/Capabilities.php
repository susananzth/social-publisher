<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Enums\PostType;
use App\Enums\PublishMode;

/** Qué permite una red, por tipo de contenido. */
final readonly class Capabilities
{
    /**
     * @param  list<PostType>  $automatic  Tipos que la API publica sola.
     * @param  list<PostType>  $assisted  Tipos que van por modo asistido.
     */
    public function __construct(
        public array $automatic,
        public array $assisted = [],
    ) {}

    public function modeFor(PostType $type): PublishMode
    {
        return match (true) {
            in_array($type, $this->automatic, true) => PublishMode::Automatic,
            in_array($type, $this->assisted, true) => PublishMode::Assisted,
            default => PublishMode::Unsupported,
        };
    }
}
