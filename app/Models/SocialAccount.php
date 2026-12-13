<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Network;
use App\Enums\SocialAccountStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SocialAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Página de Facebook, cuenta de Instagram u otra cuenta conectada a una marca.
 *
 * @property int $id
 * @property int $brand_id
 * @property Network $network
 * @property string $external_id
 * @property string $name
 * @property string|null $username
 * @property string|null $access_token
 * @property CarbonImmutable|null $token_expires_at
 * @property SocialAccountStatus $status
 * @property-read Brand $brand
 */
#[Fillable(['network', 'external_id', 'name', 'username', 'access_token', 'token_expires_at', 'status'])]
#[Hidden(['access_token'])]
final class SocialAccount extends Model
{
    /** @use HasFactory<SocialAccountFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'network' => Network::class,
            'status' => SocialAccountStatus::class,
            'access_token' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
        ];
    }
}
