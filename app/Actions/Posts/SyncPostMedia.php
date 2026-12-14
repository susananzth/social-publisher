<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;

/** Deja en la publicación los archivos de la biblioteca indicados, en ese orden. */
final readonly class SyncPostMedia
{
    /**
     * @param  list<int>  $mediaIds  Solo archivos de la misma marca; los demás se ignoran.
     */
    public function handle(Post $post, array $mediaIds): void
    {
        $valid = $post->brand->mediaAssets()->whereIn('id', $mediaIds)->pluck('id')->all();
        $sync = [];

        foreach (array_values(array_unique(array_filter($mediaIds, static fn (int $id): bool => in_array($id, $valid, true)))) as $position => $id) {
            $sync[$id] = ['position' => $position];
        }

        $post->media()->sync($sync);
    }
}
