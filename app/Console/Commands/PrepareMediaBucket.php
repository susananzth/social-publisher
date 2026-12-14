<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/**
 * Crea el bucket de medios y le pone CORS y la regla de limpieza de subidas abandonadas.
 *
 * Para desarrollo (RustFS) y la modalidad autoalojada. En producción (Cloudflare R2) el bucket
 * se configura en su panel, con las mismas reglas.
 */
#[Signature('media:prepare-bucket')]
#[Description('Crea el bucket de medios con CORS y limpieza de subidas abandonadas')]
final class PrepareMediaBucket extends Command
{
    /** Días que vive una subida temporal que nadie guardó. */
    public const int ABANDONED_UPLOAD_DAYS = 1;

    public function handle(): int
    {
        $disk = Storage::disk('media');

        if (! $disk instanceof AwsS3V3Adapter) {
            $this->components->error('El disco media no es un bucket S3.');

            return self::FAILURE;
        }

        /** @var S3Client $client */
        $client = $disk->getClient();
        $bucket = config()->string('filesystems.disks.media.bucket');

        if (! $client->doesBucketExistV2($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
            $this->components->info(sprintf('Bucket %s creado.', $bucket));
        }

        // El navegador sube directo al bucket (URL firmada) y luego muestra los archivos.
        $client->putBucketCors([
            'Bucket' => $bucket,
            'CORSConfiguration' => ['CORSRules' => [[
                'AllowedOrigins' => [rtrim(config()->string('app.url'), '/')],
                'AllowedMethods' => ['GET', 'HEAD', 'PUT'],
                'AllowedHeaders' => ['*'],
                'ExposeHeaders' => ['ETag'],
                'MaxAgeSeconds' => 3600,
            ]]],
        ]);

        try {
            $client->putBucketLifecycleConfiguration([
                'Bucket' => $bucket,
                'LifecycleConfiguration' => ['Rules' => [[
                    'ID' => 'subidas-abandonadas',
                    'Status' => 'Enabled',
                    'Filter' => ['Prefix' => config()->string('livewire.temporary_file_upload.directory').'/'],
                    'Expiration' => ['Days' => self::ABANDONED_UPLOAD_DAYS],
                ]]],
            ]);
        } catch (S3Exception $e) {
            $this->components->warn('El bucket no aceptó la regla de limpieza: '.$e->getAwsErrorMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Bucket %s listo (CORS y limpieza de subidas abandonadas).', $bucket));

        return self::SUCCESS;
    }
}
