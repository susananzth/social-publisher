<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Models\Brand;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use LogicException;

/**
 * Por defecto: una foto JPEG cuadrada ya procesada.
 *
 * @extends Factory<MediaAsset>
 */
final class MediaAssetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'path' => fn (array $attributes): string => sprintf('%s/media/%s.jpg', MediaAsset::directoryFor($this->brandId($attributes)), Str::ulid()),
            'original_name' => 'foto.jpg',
            'status' => MediaStatus::Ready,
            'kind' => MediaKind::Image,
            'mime_type' => 'image/jpeg',
            'size_bytes' => 500_000,
            'width' => 1080,
            'height' => 1080,
        ];
    }

    public function processing(): static
    {
        return $this->state([
            'status' => MediaStatus::Processing,
            'kind' => null,
            'mime_type' => null,
            'size_bytes' => null,
            'width' => null,
            'height' => null,
        ]);
    }

    /** Video vertical 9:16 de 30 segundos (sirve para reel e historia). */
    public function video(int $seconds = 30): static
    {
        return $this->state([
            'path' => fn (array $attributes): string => sprintf('%s/media/%s.mp4', MediaAsset::directoryFor($this->brandId($attributes)), Str::ulid()),
            'original_name' => 'video.mp4',
            'kind' => MediaKind::Video,
            'mime_type' => 'video/mp4',
            'size_bytes' => 20_000_000,
            'width' => 1080,
            'height' => 1920,
            'duration_ms' => $seconds * 1000,
            'frame_rate' => 30.0,
        ]);
    }

    public function gif(): static
    {
        return $this->state([
            'original_name' => 'animacion.gif',
            'kind' => MediaKind::Gif,
            'mime_type' => 'image/gif',
            'size_bytes' => 2_000_000,
            'width' => 480,
            'height' => 480,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     */
    private function brandId(array $attributes): int
    {
        $brand = $attributes['brand_id'] ?? null;

        return match (true) {
            $brand instanceof Brand => $brand->id,
            is_int($brand) => $brand,
            default => throw new LogicException('MediaAsset necesita brand_id.'),
        };
    }
}
