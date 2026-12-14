<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\Pages\Concerns;

use App\Actions\Posts\SyncPostMedia;
use App\Models\Post;

/** Los archivos no son una columna: se sacan del formulario y se guardan aparte, en orden. */
trait HandlesPostMedia
{
    /** @var list<int> */
    private array $mediaIds = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function extractMedia(array $data): array
    {
        /** @var list<array{asset?: int|string|null}> $items */
        $items = $data['media'] ?? [];
        unset($data['media']);

        $this->mediaIds = array_values(array_map(
            static fn (array $item): int => (int) $item['asset'],
            array_filter($items, static fn (array $item): bool => ! empty($item['asset'])),
        ));

        return $data;
    }

    protected function syncMedia(Post $post): void
    {
        resolve(SyncPostMedia::class)->handle($post, $this->mediaIds);
    }
}
