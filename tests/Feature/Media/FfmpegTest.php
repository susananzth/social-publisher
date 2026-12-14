<?php

declare(strict_types=1);

use App\Enums\MediaKind;
use App\Services\Media\Ffmpeg;
use App\Services\Media\MediaToolFailed;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * Con los binarios reales (vienen en la imagen de Docker). El CI corre sin ffmpeg y las omite;
 * ProcessMediaAssetTest cubre el flujo con el proceso falso.
 */

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/ffmpeg-test-'.uniqid();
    File::ensureDirectoryExists($this->dir);
});

afterEach(function (): void {
    File::deleteDirectory($this->dir);
});

it('lee, convierte y hace miniaturas de archivos reales', function (): void {
    $png = makeSample($this->dir, 'a.png', ['-f', 'lavfi', '-i', 'testsrc=size=1080x1350:rate=1', '-frames:v', '1']);
    $webm = makeSample($this->dir, 'v.webm', ['-f', 'lavfi', '-i', 'testsrc=size=640x360:rate=25', '-f', 'lavfi', '-i', 'sine', '-t', '3', '-c:v', 'libvpx-vp9', '-c:a', 'libopus']);
    $ffmpeg = resolve(Ffmpeg::class);

    $ffmpeg->toJpeg($png, $this->dir.'/a.jpg');
    $ffmpeg->toMp4($webm, $this->dir.'/v.mp4', reencode: true);
    $ffmpeg->thumbnail($this->dir.'/v.mp4', $this->dir.'/t.jpg', atSecond: 1);

    expect($ffmpeg->probe($this->dir.'/a.jpg'))->isJpeg()->toBeTrue()->width->toBe(1080)
        ->and($ffmpeg->probe($this->dir.'/v.mp4'))
        ->kind->toBe(MediaKind::Video)
        ->hasPublishableCodecs()->toBeTrue()
        ->frameRate->toBe(25.0)
        ->and($ffmpeg->probe($this->dir.'/t.jpg'))->width->toBe(480)->height->toBe(270);
})->skip(fn (): bool => ! ffmpegAvailable(), 'ffmpeg no está instalado');

it('falla con un archivo que no es imagen ni video', function (): void {
    file_put_contents($this->dir.'/texto.txt', 'hola');

    resolve(Ffmpeg::class)->probe($this->dir.'/texto.txt');
})->throws(MediaToolFailed::class, 'No se pudo leer el archivo')
    ->skip(fn (): bool => ! ffmpegAvailable(), 'ffmpeg no está instalado');

it('falla si ffprobe no devuelve JSON', function (): void {
    Process::fake(['*' => Process::result('no es json', exitCode: 1)]);

    resolve(Ffmpeg::class)->probe('/x');
})->throws(MediaToolFailed::class, 'No se pudo leer el archivo');

it('falla si ffprobe termina con error aunque escriba JSON', function (): void {
    Process::fake(['*' => Process::result('{"streams":[{"codec_type":"video","width":1,"height":1}]}', exitCode: 1)]);

    resolve(Ffmpeg::class)->probe('/x');
})->throws(MediaToolFailed::class, 'No se pudo leer el archivo');

it('informa el error de ffmpeg al convertir', function (): void {
    Process::fake(['*' => Process::result(errorOutput: "  Invalid data found  \n", exitCode: 1)]);

    resolve(Ffmpeg::class)->toJpeg('/x', '/y');
})->throws(MediaToolFailed::class, 'No se pudo convertir el archivo: Invalid data found');

it('arma los comandos de ffmpeg esperados', function (): void {
    Process::fake();
    config(['media.ffmpeg' => '/bin/ffmpeg', 'media.thumbnail_width' => 320]);
    $ffmpeg = resolve(Ffmpeg::class);

    $ffmpeg->toMp4('in', 'out.mp4', reencode: false);
    $ffmpeg->thumbnail('in', 'thumb.jpg');

    Process::assertRan(fn ($process): bool => $process->command === ['/bin/ffmpeg', '-v', 'error', '-y', '-i', 'in', '-map', '0:v:0', '-map', '0:a:0?', '-c', 'copy', '-movflags', '+faststart', 'out.mp4']);
    Process::assertRan(fn ($process): bool => $process->command === ['/bin/ffmpeg', '-v', 'error', '-y', '-i', 'in', '-vf', "scale='min(320,iw)':-2", '-frames:v', '1', '-q:v', '4', 'thumb.jpg']);
});

it('recorta a los últimos 500 caracteres un error largo de ffmpeg', function (): void {
    expect(MediaToolFailed::conversion(str_repeat('a', 600).str_repeat('b', 500))->getMessage())
        ->toBe('No se pudo convertir el archivo: '.str_repeat('b', 500));
});
