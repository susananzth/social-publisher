<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Exceptions\CannotReschedulePost;
use App\Models\Post;
use Carbon\CarbonImmutable;

/**
 * Mueve una publicación a otro día conservando su hora (en la zona de la marca).
 * Si todavía no tenía fecha, queda a las 09:00. No autoriza: quien la llama revisa PostPolicy::reschedule().
 */
final readonly class ReschedulePost
{
    public const string DEFAULT_TIME = '09:00';

    public function handle(Post $post, CarbonImmutable $day): Post
    {
        throw_unless($post->status->canReschedule(), CannotReschedulePost::status($post->status));

        $timezone = $post->brand->timezone;
        $time = $post->scheduled_at?->setTimezone($timezone)->format('H:i:s') ?? self::DEFAULT_TIME.':00';
        $target = CarbonImmutable::parse($day->format('Y-m-d').' '.$time, $timezone);

        throw_if($target->isPast(), CannotReschedulePost::inThePast());

        // Se guarda en UTC: Laravel escribe la hora tal como viene, sin convertir la zona.
        $post->scheduled_at = $target->utc();
        $post->save();

        return $post;
    }
}
