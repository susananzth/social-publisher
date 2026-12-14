<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Facades\Process;
use JsonException;

/**
 * Lee y convierte archivos locales con ffprobe y ffmpeg.
 *
 * 💡 Decisión: el proceso de Laravel (Process) y no pbmedia/laravel-ffmpeg: solo hacen falta
 * cuatro comandos, se prueban con Process::fake() y no suma dependencias.
 */
final class Ffmpeg
{
    public function probe(string $path): ProbeResult
    {
        $result = Process::timeout(60)->run([
            config()->string('media.ffprobe'), '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $path,
        ]);

        try {
            $data = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw MediaToolFailed::unreadable();
        }

        return ($result->successful() && is_array($data) ? ProbeResult::fromFfprobe($data) : null)
            ?? throw MediaToolFailed::unreadable();
    }

    /** Imagen en otro formato (PNG, WebP…) → JPEG de alta calidad. La transparencia queda en blanco. */
    public function toJpeg(string $input, string $output): void
    {
        $this->run([
            '-i', $input,
            '-vf', 'format=rgba,split[bg][fg];[bg]drawbox=c=white:t=fill[w];[w][fg]overlay=format=auto,format=yuvj444p',
            '-frames:v', '1', '-q:v', '2', $output,
        ]);
    }

    /**
     * Video → MP4 con el índice al inicio (las redes lo exigen). Si los códecs ya sirven solo se
     * reordena (sin recomprimir); si no, se convierte a H.264 + AAC.
     */
    public function toMp4(string $input, string $output, bool $reencode): void
    {
        $codecs = $reencode
            ? ['-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k']
            : ['-c', 'copy'];

        $this->run(['-i', $input, '-map', '0:v:0', '-map', '0:a:0?', ...$codecs, '-movflags', '+faststart', $output]);
    }

    /** Miniatura JPEG del cuadro en el segundo indicado (0 para imágenes y GIF). */
    public function thumbnail(string $input, string $output, int $atSecond = 0): void
    {
        $width = config()->integer('media.thumbnail_width');

        $this->run([
            ...($atSecond > 0 ? ['-ss', (string) $atSecond] : []),
            '-i', $input,
            '-vf', sprintf("scale='min(%d,iw)':-2", $width),
            '-frames:v', '1', '-q:v', '4', $output,
        ]);
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments): void
    {
        $result = Process::timeout(config()->integer('media.convert_timeout'))
            ->run([config()->string('media.ffmpeg'), '-v', 'error', '-y', ...$arguments]);

        if ($result->failed()) {
            throw MediaToolFailed::conversion($result->errorOutput());
        }
    }
}
