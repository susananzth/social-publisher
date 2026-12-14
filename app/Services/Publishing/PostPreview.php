<?php

declare(strict_types=1);

namespace App\Services\Publishing;

use App\Enums\Network;
use App\Enums\PostType;
use App\Models\MediaAsset;

/**
 * Lo que hace falta para dibujar cómo se verá una publicación en su red.
 * Es una aproximación: cada red cambia su diseño, pero respeta proporciones y cortes de texto.
 */
final readonly class PostPreview
{
    /** Caracteres que se ven antes del "más…" (Instagram corta cerca de 125; Facebook, cerca de 480). */
    private const array FOLD = ['instagram' => 125, 'facebook' => 480];

    /**
     * @param  list<MediaAsset>  $media  En el orden en que se publican.
     */
    private function __construct(
        public ?Network $network,
        public string $name,
        public ?string $username,
        public PostType $type,
        public string $caption,
        public array $media,
    ) {}

    /**
     * @param  list<MediaAsset>  $media
     */
    public static function make(?Network $network, ?string $name, ?string $username, PostType $type, ?string $caption, array $media): self
    {
        return new self(
            $network,
            $name ?? 'Tu cuenta',
            $username,
            $type,
            (string) $caption,
            $media,
        );
    }

    /** Texto visible antes de "más…". */
    public function visibleCaption(): string
    {
        $fold = self::FOLD[$this->network->value ?? ''] ?? 125;

        return mb_strlen($this->caption) > $fold ? mb_rtrim(mb_substr($this->caption, 0, $fold)) : $this->caption;
    }

    public function isCaptionCut(): bool
    {
        return $this->visibleCaption() !== $this->caption;
    }

    /** Las historias no llevan texto: se ven solo los archivos. */
    public function showsCaption(): bool
    {
        return $this->type !== PostType::Story && mb_trim($this->caption) !== '';
    }

    /** Proporción ancho/alto del marco donde se ven los archivos. */
    public function frameRatio(): float
    {
        if ($this->type === PostType::Story || $this->type === PostType::Reel) {
            return 9 / 16;
        }

        $first = $this->first()?->aspectRatio() ?? 1.0;

        // Instagram recorta el feed entre 4:5 y 1,91:1; Facebook muestra casi cualquier proporción.
        return $this->network === Network::Instagram ? max(4 / 5, min(1.91, $first)) : max(0.5, min(2.0, $first));
    }

    public function first(): ?MediaAsset
    {
        return $this->media[0] ?? null;
    }

    public function isCarousel(): bool
    {
        return count($this->media) > 1;
    }

    /**
     * Avisos de lo que se verá distinto de como se subió.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        $notes = [];
        $first = $this->first()?->aspectRatio();

        if ($this->media === []) {
            $notes[] = 'Aún no hay archivos.';
        }

        if ($this->type === PostType::Story && $this->caption !== '') {
            $notes[] = 'Las historias no llevan texto.';
        }

        if ($first !== null && abs($this->frameRatio() - $first) > 0.02) {
            $notes[] = 'La red recortará el primer archivo para ajustarlo al marco.';
        }

        if ($this->isCaptionCut()) {
            $notes[] = 'La red mostrará "más…" y ocultará el resto del texto.';
        }

        return $notes;
    }
}
