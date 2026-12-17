<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Models\MediaAsset;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Red de seguridad del bucket: borra los archivos bajo `brands/` que ningún registro usa
 * (un proceso que falló entre subir y registrar, una conversión a medias). Solo toca los que
 * tienen más de unas horas, para no pisar una subida o una conversión en curso.
 * Lo que queda en `livewire-tmp/` lo borra la regla de ciclo de vida del bucket (media:prepare-bucket).
 */
final class SweepOrphanMedia
{
    public function handle(?CarbonImmutable $now = null): int
    {
        $hours = config()->integer('media.retention.orphan_hours');

        if ($hours <= 0) {
            return 0;
        }

        $cutoff = ($now ?? CarbonImmutable::now())->subHours($hours)->getTimestamp();
        $disk = Storage::disk(MediaAsset::DISK);
        $count = 0;

        foreach ($disk->directories('brands') as $directory) {
            $brandId = basename($directory);

            // Solo carpetas con la forma brands/{id}: nada ajeno se toca.
            if (! ctype_digit($brandId)) {
                continue;
            }

            $count += $this->sweep($disk, $directory, (int) $brandId, $cutoff);
        }

        return $count;
    }

    private function sweep(Filesystem $disk, string $directory, int $brandId, int $cutoff): int
    {
        /** @var array<string, true> $referenced */
        $referenced = [];

        foreach (MediaAsset::query()->where('brand_id', $brandId)->get(['path', 'thumbnail_path']) as $asset) {
            $referenced[$asset->path] = true;

            if ($asset->thumbnail_path !== null) {
                $referenced[$asset->thumbnail_path] = true;
            }
        }

        $orphans = array_values(array_filter(
            $disk->allFiles($directory),
            static fn (string $path): bool => ! isset($referenced[$path]) && $disk->lastModified($path) < $cutoff,
        ));

        $disk->delete($orphans);

        return count($orphans);
    }
}
