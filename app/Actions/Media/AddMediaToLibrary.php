<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Jobs\ProcessMediaAssetJob;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Registra en la biblioteca los archivos ya subidos al bucket y los manda a procesar. */
final class AddMediaToLibrary
{
    /**
     * @param  array<string, string>  $uploads  ruta en el bucket → nombre original del archivo
     * @return list<MediaAsset>
     */
    public function handle(Brand $brand, ?User $uploader, array $uploads): array
    {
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
}
