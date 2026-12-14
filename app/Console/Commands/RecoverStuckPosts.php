<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Notifications\PostNeedsAttention;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Si un proceso murió a mitad de publicar, la publicación queda "publicando" para siempre.
 * No se reintenta sola (podría duplicarse en la red): pasa a fallida y avisa para que alguien revise.
 */
#[Signature('posts:recover-stuck')]
#[Description('Marca como fallidas las publicaciones que llevan demasiado tiempo en "publicando"')]
final class RecoverStuckPosts extends Command
{
    public function handle(): int
    {
        $limit = CarbonImmutable::now()->subMinutes(config()->integer('publishing.stuck_after_minutes'));
        $count = 0;

        Post::query()
            ->where('status', PostStatus::Publishing)
            ->where('updated_at', '<', $limit)
            ->each(function (Post $post) use ($limit, &$count): void {
                $recovered = Post::query()
                    ->whereKey($post->id)
                    ->where('status', PostStatus::Publishing)
                    ->where('updated_at', '<', $limit)
                    ->update([
                        'status' => PostStatus::Failed,
                        'last_error' => 'La publicación se interrumpió. Revisa en la red si salió antes de reintentarla.',
                    ]);

                if ($recovered === 1) {
                    PostNeedsAttention::send($post->refresh());
                    $count++;
                }
            });

        $this->info(sprintf('%d publicaciones recuperadas.', $count));

        return self::SUCCESS;
    }
}
