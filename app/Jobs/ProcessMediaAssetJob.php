<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Media\ProcessMediaAsset;
use App\Enums\MediaStatus;
use App\Models\MediaAsset;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Procesa en la cola un archivo recién subido (ver ProcessMediaAsset). */
#[\Illuminate\Queue\Attributes\DeleteWhenMissingModels]
#[\Illuminate\Queue\Attributes\Timeout(2100)]
#[\Illuminate\Queue\Attributes\Tries(2)]
final class ProcessMediaAssetJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public MediaAsset $asset)
    {
        $this->onConnection(config()->string('media.queue_connection'))->onQueue(config()->string('media.queue'));
    }

    public function uniqueId(): string
    {
        return (string) $this->asset->id;
    }

    public function handle(ProcessMediaAsset $process): void
    {
        if ($this->asset->status === MediaStatus::Processing) {
            $process->handle($this->asset);
        }
    }

    /** Un error inesperado (bucket caído, etc.) deja el archivo marcado, no en "procesando" para siempre. */
    public function failed(?Throwable $exception): void
    {
        $this->asset->forceFill([
            'status' => MediaStatus::Failed,
            'error' => 'No se pudo procesar el archivo. Vuelve a subirlo.',
        ])->save();
    }
}
