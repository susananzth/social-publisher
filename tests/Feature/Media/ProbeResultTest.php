<?php

declare(strict_types=1);

use App\Enums\MediaKind;
use App\Services\Media\ProbeResult;

/**
 * @param  list<array<string, mixed>>  $streams
 */
function probeOf(string $format, array $streams, ?string $duration = null): ?ProbeResult
{
    return ProbeResult::fromFfprobe(['format' => ['format_name' => $format, 'duration' => $duration], 'streams' => $streams]);
}

it('reconoce un JPEG', function (): void {
    $probe = probeOf('image2', [['codec_type' => 'video', 'codec_name' => 'mjpeg', 'width' => 1080, 'height' => 1350]]);

    expect($probe)
        ->kind->toBe(MediaKind::Image)
        ->width->toBe(1080)
        ->height->toBe(1350)
        ->durationMs->toBeNull()
        ->frameRate->toBeNull()
        ->and($probe?->isJpeg())->toBeTrue();
});

it('una imagen que no es JPEG se debe convertir', function (): void {
    expect(probeOf('png_pipe', [['codec_type' => 'video', 'codec_name' => 'png', 'width' => 10, 'height' => 10]])?->isJpeg())->toBeFalse();
});

it('reconoce un GIF', function (): void {
    expect(probeOf('gif', [['codec_type' => 'video', 'codec_name' => 'gif', 'width' => 320, 'height' => 240]]))
        ->kind->toBe(MediaKind::Gif)
        ->isJpeg()->toBeFalse();
});

it('lee duración, cuadros por segundo y códecs de un video', function (): void {
    $probe = probeOf('mov,mp4,m4a,3gp,3g2,mj2', [
        ['codec_type' => 'video', 'codec_name' => 'h264', 'width' => 1080, 'height' => 1920, 'avg_frame_rate' => '30000/1001'],
        ['codec_type' => 'audio', 'codec_name' => 'aac'],
    ], '12.3456');

    expect($probe)
        ->kind->toBe(MediaKind::Video)
        ->durationMs->toBe(12346)
        ->frameRate->toBe(29.97)
        ->videoCodec->toBe('h264')
        ->audioCodec->toBe('aac')
        ->and($probe?->hasPublishableCodecs())->toBeTrue();
});

it('decide si un video solo se reordena o se recomprime', function (string $format, string $video, ?string $audio, bool $publishable): void {
    $streams = [['codec_type' => 'video', 'codec_name' => $video, 'width' => 640, 'height' => 360, 'avg_frame_rate' => '25/1']];

    if ($audio !== null) {
        $streams[] = ['codec_type' => 'audio', 'codec_name' => $audio];
    }

    expect(probeOf($format, $streams, '3')?->hasPublishableCodecs())->toBe($publishable);
})->with([
    'MP4 H.264 sin audio' => ['mov,mp4,m4a,3gp,3g2,mj2', 'h264', null, true],
    'MOV HEVC con AAC' => ['mov,mp4,m4a,3gp,3g2,mj2', 'hevc', 'aac', true],
    'WebM VP9' => ['matroska,webm', 'vp9', 'opus', false],
    'MP4 con audio MP3' => ['mov,mp4,m4a,3gp,3g2,mj2', 'h264', 'mp3', false],
    'AVI con H.264' => ['avi', 'h264', 'aac', false],
]);

it('sin cuadros por segundo válidos los deja vacíos', function (mixed $rate): void {
    expect(probeOf('matroska,webm', [['codec_type' => 'video', 'codec_name' => 'vp9', 'width' => 2, 'height' => 2, 'avg_frame_rate' => $rate]], 'N/A'))
        ->frameRate->toBeNull()
        ->durationMs->toBeNull();
})->with(['0/0', '30/0', '0/1', 'x/y', '25', null]);

it('lee cuadros por segundo enteros', function (): void {
    expect(probeOf('matroska,webm', [['codec_type' => 'video', 'codec_name' => 'vp9', 'width' => 2, 'height' => 2, 'avg_frame_rate' => '1/1']], '1'))
        ->frameRate->toBe(1.0);
});

it('ignora la carátula de un audio y lo rechaza', function (): void {
    expect(probeOf('mp3', [
        ['codec_type' => 'audio', 'codec_name' => 'mp3'],
        ['codec_type' => 'video', 'codec_name' => 'mjpeg', 'width' => 500, 'height' => 500, 'disposition' => ['attached_pic' => 1]],
    ], '180'))->toBeNull();
});

it('rechaza lo que no tiene imagen o no tiene medidas', function (array $data): void {
    expect(ProbeResult::fromFfprobe($data))->toBeNull();
})->with([
    'vacío' => [[]],
    'solo audio' => [['format' => ['format_name' => 'wav'], 'streams' => [['codec_type' => 'audio']]]],
    'sin medidas' => [['format' => ['format_name' => 'image2'], 'streams' => [['codec_type' => 'video', 'width' => 0, 'height' => 10]]]],
]);
