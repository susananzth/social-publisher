<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BrandRole;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Override;

/**
 * Pertenencia de un usuario a una marca, con su rol.
 *
 * @property int $id
 * @property int $brand_id
 * @property int $user_id
 * @property BrandRole $role
 */
#[Table(name: 'brand_user')]
final class Membership extends Pivot
{
    #[Override]
    public $incrementing = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => BrandRole::class,
        ];
    }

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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Es la única persona administradora de su marca. */
    public function isLastAdmin(): bool
    {
        return $this->role === BrandRole::Admin
            && self::query()->where('brand_id', $this->brand_id)->where('role', BrandRole::Admin)->count() === 1;
    }
}
