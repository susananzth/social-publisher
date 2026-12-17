<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Exceptions\CannotReschedulePost;
use App\Models\Post;
use Carbon\CarbonImmutable;

/**
 * Mueve una publicación a otro día conservando su hora (en la zona de la marca).
 * Si se da una hora (0–23), la cambia también y conserva los minutos.
 * Si todavía no tenía fecha, queda a las 09:00, o en punto de la hora dada.
 * No autoriza: quien la llama revisa PostPolicy::reschedule().
 */
final readonly class ReschedulePost
{
    public const string DEFAULT_TIME = '09:00';

    public function handle(Post $post, CarbonImmutable $day, ?int $hour = null): Post
    {
        throw_unless($post->status->canReschedule(), CannotReschedulePost::status($post->status));
        throw_if($hour !== null && ($hour < 0 || $hour > 23), CannotReschedulePost::invalidHour());

        $timezone = $post->brand->timezone;
        $current = $post->scheduled_at?->setTimezone($timezone);
        $time = match (true) {
            $hour !== null => sprintf('%02d:%s', $hour, $current?->format('i:s') ?? '00:00'),
            $current instanceof CarbonImmutable => $current->format('H:i:s'),
            default => self::DEFAULT_TIME.':00',
        };
        $target = CarbonImmutable::parse($day->format('Y-m-d').' '.$time, $timezone);

        throw_if($target->isPast(), CannotReschedulePost::inThePast());

        // Se guarda en UTC: Laravel escribe la hora tal como viene, sin convertir la zona.
        $post->scheduled_at = $target->utc();
        $post->save();

        return $post;
    }
}
