<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaKind;

/** Lo que ffprobe dice de un archivo. */
final readonly class ProbeResult
{
    /** Contenedores de video que todas las redes aceptan. */
    private const array PUBLISHABLE_CONTAINERS = ['mov', 'mp4'];

    private const array PUBLISHABLE_VIDEO_CODECS = ['h264', 'hevc'];

    private const array PUBLISHABLE_AUDIO_CODECS = ['aac'];

    public function __construct(
        public MediaKind $kind,
        public string $format,
        public ?string $videoCodec,
        public ?string $audioCodec,
        public int $width,
        public int $height,
        public ?int $durationMs = null,
        public ?float $frameRate = null,
    ) {}

    /**
     * Lee la salida JSON de `ffprobe -show_format -show_streams`. Devuelve null si no hay imagen ni video.
     *
     * @param  array<mixed>  $data
     */
    public static function fromFfprobe(array $data): ?self
    {
        $streams = array_values(array_filter(is_array($data['streams'] ?? null) ? $data['streams'] : [], is_array(...)));
        // La carátula de un MP3 también es un "video": se ignora.
        $video = array_find($streams, static fn (array $s): bool => ($s['codec_type'] ?? null) === 'video'
            && self::int(is_array($s['disposition'] ?? null) ? $s['disposition']['attached_pic'] ?? 0 : 0) === 0);
        $audio = array_find($streams, static fn (array $s): bool => ($s['codec_type'] ?? null) === 'audio');
        $formatData = is_array($data['format'] ?? null) ? $data['format'] : [];

        if ($video === null || self::int($video['width'] ?? 0) === 0 || self::int($video['height'] ?? 0) === 0) {
            return null;
        }

        $format = self::string($formatData['format_name'] ?? '') ?? '';
        $kind = match (true) {
            $format === 'gif' => MediaKind::Gif,
            $format === 'image2' || str_ends_with($format, '_pipe') => MediaKind::Image,
            default => MediaKind::Video,
        };
        $isVideo = $kind === MediaKind::Video;
        $duration = $formatData['duration'] ?? null;

        return new self(
            kind: $kind,
            format: $format,
            videoCodec: self::string($video['codec_name'] ?? null),
            audioCodec: $audio === null ? null : self::string($audio['codec_name'] ?? null),
            width: self::int($video['width']),
            height: self::int($video['height']),
            durationMs: $isVideo && is_numeric($duration) ? (int) round((float) $duration * 1000) : null,
            frameRate: $isVideo ? self::frameRate($video['avg_frame_rate'] ?? null) : null,
        );
    }

    /** JPEG tal cual: no se toca (los originales no se recomprimen). */
    public function isJpeg(): bool
    {
        return $this->kind === MediaKind::Image && $this->videoCodec === 'mjpeg';
    }

    /** Video con contenedor y códecs que aceptan las redes: basta reordenarlo, sin recomprimir. */
    public function hasPublishableCodecs(): bool
    {
        return array_intersect(explode(',', $this->format), self::PUBLISHABLE_CONTAINERS) !== []
            && in_array($this->videoCodec, self::PUBLISHABLE_VIDEO_CODECS, true)
            && ($this->audioCodec === null || in_array($this->audioCodec, self::PUBLISHABLE_AUDIO_CODECS, true));
    }

    /** "30000/1001" → 29.97 */
    private static function frameRate(mixed $value): ?float
    {
        if (! is_string($value) || ! str_contains($value, '/')) {
            return null;
        }

        [$num, $den] = explode('/', $value);
        $num = is_numeric($num) ? (float) $num : 0.0;
        $den = is_numeric($den) ? (float) $den : 0.0;

        return $den > 0 && $num > 0 ? round($num / $den, 2) : null;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
