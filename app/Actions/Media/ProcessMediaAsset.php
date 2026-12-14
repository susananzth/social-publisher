<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\MediaAsset;
use App\Services\Media\Ffmpeg;
use App\Services\Media\MediaToolFailed;
use App\Services\Media\ProbeResult;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lee un archivo recién subido, lo deja en un formato que aceptan todas las redes y crea su miniatura.
 *
 * - JPEG, GIF y video MP4/MOV con H.264/HEVC + AAC: se conservan (el video solo se reordena para
 *   que el índice quede al inicio, sin recomprimir).
 * - Otras imágenes (PNG, WebP…) → JPEG. Otros videos (WebM, AVI…) → MP4 H.264 + AAC.
 *   El archivo convertido reemplaza al original.
 */
final readonly class ProcessMediaAsset
{
    public function __construct(private Ffmpeg $ffmpeg) {}

    public function handle(MediaAsset $asset): MediaAsset
    {
        $disk = Storage::disk(MediaAsset::DISK);
        // Sin mutación: alterar esta ruta crea carpetas fuera de /tmp (en la raíz del proyecto).
        $workDir = sys_get_temp_dir().'/media-'.Str::ulid(); // @pest-mutate-ignore
        File::ensureDirectoryExists($workDir);

        try {
            $input = $workDir.'/original';
            $this->download($disk, $asset->path, $input);
            $probe = $this->ffmpeg->probe($input);

            [$file, $extension, $mime] = $this->normalize($probe, $input, $workDir);

            if ($file !== $input) {
                $probe = $this->ffmpeg->probe($file);
            }

            $thumbnail = $workDir.'/thumb.jpg';
            $this->ffmpeg->thumbnail($file, $thumbnail, $this->thumbnailSecond($probe));

            $this->store($asset, $disk, $file, $extension, $mime, $thumbnail, $probe);
        } catch (MediaToolFailed $e) {
            $asset->status = MediaStatus::Failed;
            $asset->error = $e->getMessage();
            $asset->save();
        } finally {
            File::deleteDirectory($workDir);
        }

        return $asset;
    }

    /**
     * @return array{string, string, string} archivo, extensión y tipo MIME finales
     */
    private function normalize(ProbeResult $probe, string $input, string $workDir): array
    {
        return match (true) {
            $probe->kind === MediaKind::Gif => [$input, 'gif', 'image/gif'],
            $probe->isJpeg() => [$input, 'jpg', 'image/jpeg'],
            $probe->kind === MediaKind::Image => $this->converted(fn (string $out) => $this->ffmpeg->toJpeg($input, $out), $workDir.'/converted.jpg', 'jpg', 'image/jpeg'),
            default => $this->converted(fn (string $out) => $this->ffmpeg->toMp4($input, $out, reencode: ! $probe->hasPublishableCodecs()), $workDir.'/converted.mp4', 'mp4', 'video/mp4'),
        };
    }

    /**
     * @param  callable(string): void  $convert
     * @return array{string, string, string}
     */
    private function converted(callable $convert, string $output, string $extension, string $mime): array
    {
        $convert($output);

        return [$output, $extension, $mime];
    }

    /** Videos: el segundo 1 (el primer cuadro suele ser negro), salvo que duren menos de 2 segundos. */
    private function thumbnailSecond(ProbeResult $probe): int
    {
        return $probe->kind === MediaKind::Video && (int) $probe->durationMs >= 2000 ? 1 : 0;
    }

    private function download(Filesystem $disk, string $path, string $target): void
    {
        $stream = $disk->readStream($path) ?? throw MediaToolFailed::unreadable();
        $out = $this->open($target, 'wb');
        stream_copy_to_stream($stream, $out);
        fclose($out); // @pest-mutate-ignore
        fclose($stream); // @pest-mutate-ignore
    }

    private function store(MediaAsset $asset, Filesystem $disk, string $file, string $extension, string $mime, string $thumbnail, ProbeResult $probe): void
    {
        $directory = MediaAsset::directoryFor($asset->brand_id);
        $name = Str::ulid()->toBase32();
        $oldPath = $asset->path;
        $finalPath = sprintf('%s/media/%s.%s', $directory, $name, $extension);
        $thumbPath = sprintf('%s/thumbs/%s.jpg', $directory, $name);

        foreach ([$finalPath => [$file, $mime], $thumbPath => [$thumbnail, 'image/jpeg']] as $path => [$local, $type]) {
            $stream = $this->open($local, 'rb');
            // El tipo lo usa el bucket al servir el archivo (verificado contra RustFS).
            $disk->writeStream($path, $stream, ['ContentType' => $type]); // @pest-mutate-ignore
            fclose($stream); // @pest-mutate-ignore
        }

        $asset->forceFill([
            'path' => $finalPath,
            'thumbnail_path' => $thumbPath,
            'status' => MediaStatus::Ready,
            'kind' => $probe->kind,
            'mime_type' => $mime,
            'size_bytes' => File::size($file),
            'width' => $probe->width,
            'height' => $probe->height,
            'duration_ms' => $probe->durationMs,
            'frame_rate' => $probe->frameRate,
            'error' => null,
        ])->save();

        $disk->delete($oldPath);
    }

    /**
     * @return resource
     */
    private function open(string $path, string $mode)
    {
        return fopen($path, $mode) ?: throw new RuntimeException('No se pudo abrir un archivo temporal.');
    }
}
