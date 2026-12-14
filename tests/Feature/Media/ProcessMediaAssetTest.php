<?php

declare(strict_types=1);

use App\Actions\Media\ProcessMediaAsset;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Jobs\ProcessMediaAssetJob;
use App\Models\MediaAsset;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake(MediaAsset::DISK);
});

/**
 * Simula ffprobe y ffmpeg: ffprobe responde con `$probes` (uno por llamada, en orden) y
 * ffmpeg escribe su archivo de salida.
 *
 * @param  list<array<string, mixed>>  $probes
 */
function fakeFfmpeg(array $probes): void
{
    Process::fake(function (PendingProcess $process) use (&$probes) {
        /** @var list<string> $command */
        $command = $process->command;

        if ($command[0] === 'ffprobe') {
            return Process::result((string) json_encode(array_shift($probes)));
        }

        file_put_contents(end($command), 'convertido:'.basename(end($command)));

        return Process::result();
    });
}

/**
 * @return array<string, mixed>
 */
function ffprobeJson(string $format, string $codec, int $width, int $height, ?string $audio = null, ?string $duration = null): array
{
    $streams = [['codec_type' => 'video', 'codec_name' => $codec, 'width' => $width, 'height' => $height, 'avg_frame_rate' => '30/1']];

    if ($audio !== null) {
        $streams[] = ['codec_type' => 'audio', 'codec_name' => $audio];
    }

    return ['format' => ['format_name' => $format, 'duration' => $duration], 'streams' => $streams];
}

function uploaded(string $name, string $contents = 'original'): MediaAsset
{
    $asset = MediaAsset::factory()->processing()->create(['original_name' => $name]);
    $asset->forceFill(['path' => MediaAsset::directoryFor($asset->brand_id).'/uploads/'.$name])->save();
    Storage::disk(MediaAsset::DISK)->put($asset->path, $contents);

    return $asset;
}

it('conserva un JPEG tal cual, lo mueve a la carpeta de medios y crea la miniatura', function (): void {
    fakeFfmpeg([ffprobeJson('image2', 'mjpeg', 1080, 1350)]);
    $asset = uploaded('foto.jpg', 'bytes-del-jpeg');
    $upload = $asset->path;

    resolve(ProcessMediaAsset::class)->handle($asset);

    $disk = Storage::disk(MediaAsset::DISK);
    expect($asset->refresh())
        ->status->toBe(MediaStatus::Ready)
        ->kind->toBe(MediaKind::Image)
        ->mime_type->toBe('image/jpeg')
        ->width->toBe(1080)
        ->height->toBe(1350)
        ->size_bytes->toBe(strlen('bytes-del-jpeg'))
        ->duration_ms->toBeNull()
        ->error->toBeNull()
        ->path->toStartWith("brands/{$asset->brand_id}/media/")->toEndWith('.jpg')
        ->thumbnail_path->toStartWith("brands/{$asset->brand_id}/thumbs/")
        ->and($disk->get($asset->path))->toBe('bytes-del-jpeg')
        ->and($disk->exists($asset->thumbnail_path ?? ''))->toBeTrue()
        ->and($disk->exists($upload))->toBeFalse();

    Process::assertRanTimes(fn (PendingProcess $p): bool => in_array('-ss', (array) $p->command, true), 0);
});

it('convierte a JPEG las imágenes en otros formatos', function (): void {
    fakeFfmpeg([ffprobeJson('png_pipe', 'png', 800, 800), ffprobeJson('image2', 'mjpeg', 800, 800)]);
    $asset = uploaded('logo.png');

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())
        ->status->toBe(MediaStatus::Ready)
        ->mime_type->toBe('image/jpeg')
        ->path->toEndWith('.jpg')
        ->original_name->toBe('logo.png')
        ->and(Storage::disk(MediaAsset::DISK)->get($asset->path))->toBe('convertido:converted.jpg');
});

it('conserva los GIF', function (): void {
    fakeFfmpeg([ffprobeJson('gif', 'gif', 320, 240)]);
    $asset = uploaded('baile.gif', 'gif');

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())
        ->kind->toBe(MediaKind::Gif)
        ->mime_type->toBe('image/gif')
        ->path->toEndWith('.gif')
        ->and(Storage::disk(MediaAsset::DISK)->get($asset->path))->toBe('gif');
});

it('a un video con códecs compatibles solo lo reordena', function (): void {
    $mp4 = ffprobeJson('mov,mp4,m4a,3gp,3g2,mj2', 'h264', 1080, 1920, 'aac', '15.5');
    fakeFfmpeg([$mp4, $mp4]);
    $asset = uploaded('reel.mov');

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())
        ->kind->toBe(MediaKind::Video)
        ->mime_type->toBe('video/mp4')
        ->duration_ms->toBe(15500)
        ->frame_rate->toBe(30.0)
        ->path->toEndWith('.mp4');

    Process::assertRan(fn (PendingProcess $p): bool => in_array('copy', (array) $p->command, true));
    // Miniatura en el segundo 1: el primer cuadro suele ser negro.
    Process::assertRan(fn (PendingProcess $p): bool => array_slice((array) $p->command, 4, 2) === ['-ss', '1']);
});

it('recomprime a H.264 los videos con otros códecs', function (): void {
    fakeFfmpeg([ffprobeJson('matroska,webm', 'vp9', 640, 360, 'opus', '1.5'), ffprobeJson('mov,mp4,m4a,3gp,3g2,mj2', 'h264', 640, 360, 'aac', '1.5')]);
    $asset = uploaded('clip.webm');

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())->status->toBe(MediaStatus::Ready)->duration_ms->toBe(1500);

    Process::assertRan(fn (PendingProcess $p): bool => in_array('libx264', (array) $p->command, true));
    // Menos de 2 segundos: miniatura del primer cuadro.
    Process::assertRanTimes(fn (PendingProcess $p): bool => in_array('-ss', (array) $p->command, true), 0);
});

it('marca con error lo que no es imagen ni video y conserva el archivo subido', function (): void {
    Process::fake(['*' => Process::result('{}')]);
    $asset = uploaded('notas.pdf');

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())
        ->status->toBe(MediaStatus::Failed)
        ->error->toContain('No se pudo leer el archivo')
        ->and(Storage::disk(MediaAsset::DISK)->exists($asset->path))->toBeTrue();
});

it('marca con error si la conversión falla', function (): void {
    Process::fake(fn (PendingProcess $process) => ((array) $process->command)[0] === 'ffprobe'
        ? Process::result((string) json_encode(ffprobeJson('png_pipe', 'png', 10, 10)))
        : Process::result(errorOutput: 'Conversion failed!', exitCode: 1));
    $asset = uploaded('roto.png');

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())
        ->status->toBe(MediaStatus::Failed)
        ->error->toBe('No se pudo convertir el archivo: Conversion failed!');
});

it('falla si el archivo ya no está en el bucket (el trabajo lo reintenta y luego lo marca)', function (): void {
    Process::fake();
    $asset = MediaAsset::factory()->processing()->create();

    resolve(ProcessMediaAsset::class)->handle($asset);
})->throws(League\Flysystem\UnableToReadFile::class);

it('trabaja en una carpeta temporal propia', function (): void {
    fakeFfmpeg([ffprobeJson('image2', 'mjpeg', 10, 10)]);

    resolve(ProcessMediaAsset::class)->handle(uploaded('x.jpg'));

    Process::assertRan(fn (PendingProcess $p): bool => ((array) $p->command)[0] === 'ffprobe'
        && preg_match('#^'.preg_quote(sys_get_temp_dir(), '#').'/media-[0-9A-Z]{26}/original$#', (string) end($p->command)) === 1);
});

it('toma la miniatura del segundo 1 desde los 2 segundos de video', function (): void {
    $mp4 = ffprobeJson('mov,mp4,m4a,3gp,3g2,mj2', 'h264', 1080, 1920, 'aac', '2.0');
    fakeFfmpeg([$mp4, $mp4]);

    resolve(ProcessMediaAsset::class)->handle(uploaded('corto.mp4'));

    Process::assertRan(fn (PendingProcess $p): bool => array_slice((array) $p->command, 4, 2) === ['-ss', '1']);
});

it('al reprocesar borra el error anterior', function (): void {
    fakeFfmpeg([ffprobeJson('image2', 'mjpeg', 10, 10)]);
    $asset = uploaded('x.jpg');
    $asset->forceFill(['error' => 'error viejo'])->save();

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh()->error)->toBeNull();
});

it('no deja archivos temporales', function (): void {
    fakeFfmpeg([ffprobeJson('image2', 'mjpeg', 10, 10)]);
    $before = File::glob(sys_get_temp_dir().'/media-*');

    resolve(ProcessMediaAsset::class)->handle(uploaded('x.jpg'));

    expect(File::glob(sys_get_temp_dir().'/media-*'))->toBe($before);
});

it('el trabajo procesa un archivo pendiente', function (): void {
    fakeFfmpeg([ffprobeJson('image2', 'mjpeg', 10, 10)]);
    $asset = uploaded('x.jpg');

    new ProcessMediaAssetJob($asset)->handle(resolve(ProcessMediaAsset::class));

    expect($asset->refresh()->status)->toBe(MediaStatus::Ready);
});

it('el trabajo procesa solo lo que está pendiente', function (): void {
    Process::fake();
    $ready = MediaAsset::factory()->create();

    new ProcessMediaAssetJob($ready)->handle(resolve(ProcessMediaAsset::class));

    Process::assertNothingRan();
    expect($ready->refresh()->status)->toBe(MediaStatus::Ready);
});

it('el trabajo usa la cola de medios y es único por archivo', function (): void {
    config(['media.queue_connection' => 'redis-media']);
    $asset = MediaAsset::factory()->processing()->create();
    $job = new ProcessMediaAssetJob($asset);

    expect($job)
        ->connection->toBe('redis-media')
        ->queue->toBe('media')
        ->uniqueId()->toBe((string) $asset->id);
});

it('si el trabajo falla del todo, el archivo queda con error', function (): void {
    $asset = MediaAsset::factory()->processing()->create();

    new ProcessMediaAssetJob($asset)->failed(new RuntimeException('bucket caído'));

    expect($asset->refresh())
        ->status->toBe(MediaStatus::Failed)
        ->error->toBe('No se pudo procesar el archivo. Vuelve a subirlo.');
});

it('procesa de punta a punta un PNG real', function (): void {
    $dir = sys_get_temp_dir().'/process-test-'.uniqid();
    File::ensureDirectoryExists($dir);
    $png = makeSample($dir, 'a.png', ['-f', 'lavfi', '-i', 'testsrc=size=1200x630:rate=1', '-frames:v', '1']);
    $asset = uploaded('portada.png', (string) file_get_contents($png));
    File::deleteDirectory($dir);

    resolve(ProcessMediaAsset::class)->handle($asset);

    expect($asset->refresh())
        ->status->toBe(MediaStatus::Ready)
        ->kind->toBe(MediaKind::Image)
        ->width->toBe(1200)
        ->height->toBe(630)
        ->mime_type->toBe('image/jpeg');
})->skip(fn (): bool => ! ffmpegAvailable(), 'ffmpeg no está instalado');
