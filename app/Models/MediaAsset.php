<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use Carbon\CarbonImmutable;
use Database\Factories\MediaAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Override;

/**
 * Archivo de la biblioteca de una marca (imagen, GIF o video), guardado en el disco `media`.
 *
 * @property int $id
 * @property int $brand_id
 * @property int|null $uploaded_by
 * @property string $path
 * @property string|null $thumbnail_path
 * @property string $original_name
 * @property MediaStatus $status
 * @property MediaKind|null $kind
 * @property string|null $mime_type
 * @property int|null $size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration_ms
 * @property float|null $frame_rate
 * @property string|null $error
 * @property CarbonImmutable|null $original_pruned_at
 * @property CarbonImmutable|null $expiry_notified_at
 * @property CarbonImmutable|null $created_at
 * @property-read Brand $brand
 * @property-read User|null $uploader
 * @property-read bool|null $posts_exists Solo si la consulta usó withExists('posts').
 */
#[Fillable(['uploaded_by', 'path', 'original_name'])]
final class MediaAsset extends Model
{
    /** @use HasFactory<MediaAssetFactory> */
    use HasFactory;

    public const string DISK = 'media';

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'status' => 'processing',
    ];

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsToMany<Post, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_media');
    }

    /** El original ya se borró por la retención: solo queda la miniatura. */
    public function isPruned(): bool
    {
        return $this->original_pruned_at !== null;
    }

    /** Proporción ancho/alto, o null si aún no se conoce. */
    public function aspectRatio(): ?float
    {
        return $this->width && $this->height ? $this->width / $this->height : null;
    }

    public function durationSeconds(): ?float
    {
        return $this->duration_ms === null ? null : $this->duration_ms / 1000;
    }

    /** Carpeta de la marca en el bucket: todo lo suyo vive debajo. */
    public static function directoryFor(Brand|int $brand): string
    {
        return 'brands/'.($brand instanceof Brand ? $brand->id : $brand);
    }

    protected static function booted(): void
    {
        // Al borrar el registro se borran sus archivos del bucket.
        self::deleted(static function (self $asset): void {
            Storage::disk(self::DISK)->delete(array_values(array_filter([$asset->path, $asset->thumbnail_path])));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MediaStatus::class,
            'kind' => MediaKind::class,
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_ms' => 'integer',
            'frame_rate' => 'float',
            'original_pruned_at' => 'immutable_datetime',
            'expiry_notified_at' => 'immutable_datetime',
        ];
    }
}
