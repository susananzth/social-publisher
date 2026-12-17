<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PostStatus;
use App\Enums\PostType;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Override;

/**
 * Publicación de una marca en una cuenta social.
 *
 * El estado no se asigna a mano: lo cambia TransitionPost (o PublishPost) según PostStatus.
 *
 * @property int $id
 * @property int $brand_id
 * @property int|null $social_account_id
 * @property int|null $campaign_id
 * @property int|null $created_by
 * @property PostType $type
 * @property string|null $caption
 * @property PostStatus $status
 * @property CarbonImmutable|null $scheduled_at
 * @property string $idempotency_key
 * @property CarbonImmutable|null $published_at
 * @property string|null $external_id
 * @property string|null $external_url
 * @property string|null $last_error
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property-read Brand $brand
 * @property-read SocialAccount|null $socialAccount
 * @property-read Campaign|null $campaign
 * @property-read User|null $author
 * @property-read Collection<int, MediaAsset> $media
 * @property-read Collection<int, PostAttempt> $publishAttempts
 * @property-read Collection<int, PostStatusChange> $statusChanges
 */
#[Fillable(['social_account_id', 'campaign_id', 'created_by', 'type', 'caption', 'scheduled_at'])]
final class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Archivos de la publicación, en el orden en que se publican.
     *
     * @return BelongsToMany<MediaAsset, $this>
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'post_media')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    /**
     * Intentos de publicación, del más antiguo al más reciente.
     *
     * @return HasMany<PostAttempt, $this>
     */
    public function publishAttempts(): HasMany
    {
        return $this->hasMany(PostAttempt::class)->orderBy('number');
    }

    /**
     * Cambios de estado, del más antiguo al más reciente.
     *
     * @return HasMany<PostStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(PostStatusChange::class)->orderBy('id');
    }

    /**
     * Programadas cuya hora ya llegó y que no están esperando un reintento.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function due(Builder $query, CarbonImmutable $now): void
    {
        $query->where('status', PostStatus::Scheduled)
            ->where('scheduled_at', '<=', $now)
            ->where(static function (Builder $query) use ($now): void {
                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now);
            });
    }

    protected static function booted(): void
    {
        self::creating(static function (self $post): void {
            $post->idempotency_key ??= (string) Str::uuid7();
        });

        self::created(static fn (self $post) => $post->recordStatusChange(null));

        self::updated(static function (self $post): void {
            if ($post->wasChanged('status')) {
                $from = $post->getOriginal('status');
                $post->recordStatusChange($from instanceof PostStatus ? $from : null);
            }
        });
    }

    /** Anota el estado actual como un cambio; quien lo hizo es la sesión abierta, o el sistema si no hay. */
    private function recordStatusChange(?PostStatus $from): void
    {
        $this->statusChanges()->save(new PostStatusChange([
            'user_id' => Auth::id(),
            'from_status' => $from,
            'to_status' => $this->status,
            'created_at' => now(),
        ]));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PostType::class,
            'status' => PostStatus::class,
            'scheduled_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
        ];
    }
}
