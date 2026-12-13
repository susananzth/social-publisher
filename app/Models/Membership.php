<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BrandRole;
use Illuminate\Database\Eloquent\Attributes\Table;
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
}
