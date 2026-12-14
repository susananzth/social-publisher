<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PublishOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un intento de publicar una publicación: qué pasó y cuándo. Solo lo escribe el sistema.
 *
 * @property int $id
 * @property int $post_id
 * @property int $number
 * @property PublishOutcome $outcome
 * @property string|null $message
 * @property bool $retryable
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $finished_at
 * @property-read Post $post
 */
#[\Illuminate\Database\Eloquent\Attributes\Unguarded]
#[\Illuminate\Database\Eloquent\Attributes\WithoutTimestamps]
final class PostAttempt extends Model
{
    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => PublishOutcome::class,
            'retryable' => 'boolean',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
