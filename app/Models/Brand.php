<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Marca: el espacio de trabajo (tenant) del panel.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property int|null $media_quota_mb
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'slug', 'timezone'])]
final class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<User, $this, Membership, 'membership'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Cuota de medios en bytes, o null si no hay límite. */
    public function mediaQuotaBytes(): ?int
    {
        $mb = $this->media_quota_mb ?? config()->integer('media.quota_mb');

        return $mb > 0 ? $mb * 1024 * 1024 : null;
    }

    /** Bytes que ocupan sus archivos en el bucket (sin contar los originales ya borrados). */
    public function mediaUsedBytes(): int
    {
        return (int) $this->mediaAssets()->whereNull('original_pruned_at')->sum('size_bytes');
    }

    /**
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * @return HasMany<MediaAsset, $this>
     */
    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    /**
     * @return HasMany<HashtagGroup, $this>
     */
    public function hashtagGroups(): HasMany
    {
        return $this->hasMany(HashtagGroup::class);
    }

    /**
     * @return HasMany<Campaign, $this>
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    protected static function booted(): void
    {
        // La base borra en cascada sus filas; los archivos del bucket se borran aquí.
        self::deleted(static function (self $brand): void {
            Storage::disk(MediaAsset::DISK)->deleteDirectory(MediaAsset::directoryFor($brand));
        });
    }
}
