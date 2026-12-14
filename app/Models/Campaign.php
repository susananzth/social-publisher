<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignColor;
use Carbon\CarbonImmutable;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * Campaña de una marca: agrupa publicaciones y les da un color en el calendario.
 *
 * @property int $id
 * @property int $brand_id
 * @property string $name
 * @property CampaignColor $color
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property-read Brand $brand
 */
#[Fillable(['name', 'color', 'starts_on', 'ends_on'])]
final class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'color' => CampaignColor::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }
}
