<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PostStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio de estado de una publicación: de cuál a cuál, quién y cuándo. Solo lo escribe el sistema.
 *
 * @property int $id
 * @property int $post_id
 * @property int|null $user_id
 * @property PostStatus|null $from_status
 * @property PostStatus $to_status
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
#[Unguarded]
#[WithoutTimestamps]
final class PostStatusChange extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => PostStatus::class,
            'to_status' => PostStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
