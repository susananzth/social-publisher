<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\PublishPostJob;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Cada minuto: manda a la cola las publicaciones programadas cuya hora ya llegó. */
#[Signature('posts:dispatch-due')]
#[Description('Manda a la cola las publicaciones programadas que ya vencieron')]
final class DispatchDuePosts extends Command
{
    public function handle(): int
    {
        $count = 0;

        Post::query()->due(CarbonImmutable::now())->orderBy('scheduled_at')->each(function (Post $post) use (&$count): void {
            dispatch(new PublishPostJob($post));
            $count++;
        });

        $this->info(sprintf('%d publicaciones enviadas a la cola.', $count));

        return self::SUCCESS;
    }
}
