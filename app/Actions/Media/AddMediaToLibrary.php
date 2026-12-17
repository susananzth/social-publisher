<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Exceptions\MediaQuotaExceeded;
use App\Jobs\ProcessMediaAssetJob;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Registra en la biblioteca los archivos ya subidos al bucket y los manda a procesar.
 * Si no caben en la cuota de la marca, los borra del bucket y no registra nada.
 */
final class AddMediaToLibrary
{
    /**
     * @param  array<string, string>  $uploads  ruta en el bucket → nombre original del archivo
     * @return list<MediaAsset>
     *
     * @throws MediaQuotaExceeded
     */
    public function handle(Brand $brand, ?User $uploader, array $uploads): array
    {
        $this->ensureFits($brand, array_keys($uploads));

        $assets = DB::transaction(static function () use ($brand, $uploader, $uploads): array {
            $created = [];

            foreach ($uploads as $path => $originalName) {
                $created[] = $brand->mediaAssets()->create([
                    'uploaded_by' => $uploader?->id,
                    'path' => $path,
                    'original_name' => mb_substr($originalName, 0, 255),
                ]);
            }

            return $created;
        });

        foreach ($assets as $asset) {
            dispatch(new ProcessMediaAssetJob($asset));
        }

        return $assets;
    }

    /**
     * @param  list<string>  $paths
     */
    private function ensureFits(Brand $brand, array $paths): void
    {
        $quota = $brand->mediaQuotaBytes();

        if ($quota === null) {
            return;
        }

        $disk = Storage::disk(MediaAsset::DISK);
        $used = $brand->mediaUsedBytes();
        $incoming = array_sum(array_map(static fn (string $path): int => $disk->exists($path) ? $disk->size($path) : 0, $paths));

        if ($used + $incoming > $quota) {
            $disk->delete($paths);

            throw MediaQuotaExceeded::for($quota, $used);
        }
    }
}
