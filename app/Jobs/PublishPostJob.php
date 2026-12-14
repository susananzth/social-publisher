<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Posts\PublishPost;
use App\Models\Post;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Publica en la red una publicación vencida (ver PublishPost). Los reintentos los decide PublishPost
 * (con espera y registro de intentos), no la cola: aquí un solo intento.
 */
#[\Illuminate\Queue\Attributes\DeleteWhenMissingModels]
#[\Illuminate\Queue\Attributes\Timeout(600)]
#[\Illuminate\Queue\Attributes\Tries(1)]
#[\Illuminate\Queue\Attributes\UniqueFor(900)]
final class PublishPostJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public Post $post)
    {
        $this->onConnection(config()->string('publishing.queue_connection'))->onQueue(config()->string('publishing.queue'));
    }

    public function uniqueId(): string
    {
        return (string) $this->post->id;
    }

    public function handle(PublishPost $publish): void
    {
        $publish->handle($this->post);
    }
}
