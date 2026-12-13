<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Enums\PublishMode;
use App\Enums\PublishOutcome;
use App\Models\Post;
use App\Services\Publishing\PublisherRegistry;
use App\Services\Publishing\PublishResult;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Publica una publicación programada con el conector de su red.
 *
 * Idempotente: primero "toma" la publicación pasándola de programada a publicando en una sola
 * sentencia; si otro proceso ya la tomó, no hace nada y devuelve null. La cola y los reintentos
 * llegan en el paso 1.7.
 */
final readonly class PublishPost
{
    public function __construct(private PublisherRegistry $publishers) {}

    public function handle(Post $post): ?PublishResult
    {
        $claimed = Post::query()
            ->whereKey($post->id)
            ->where('status', PostStatus::Scheduled)
            ->update(['status' => PostStatus::Publishing]);

        if ($claimed === 0) {
            return null;
        }

        $post->refresh();
        $account = $post->socialAccount;

        if ($account === null) {
            return $this->finish($post, PublishResult::failed('La cuenta de la publicación ya no está conectada.'));
        }

        $publisher = $this->publishers->for($account->network);

        $network = $account->network->label();

        $early = match ($publisher->capabilities()->modeFor($post->type)) {
            PublishMode::Automatic => null,
            PublishMode::Assisted => PublishResult::needsManualAction(
                sprintf('%s no permite publicar este tipo de contenido por la API: publícalo desde el celular.', $network),
            ),
            PublishMode::Unsupported => PublishResult::failed(
                sprintf('%s no admite publicaciones de tipo %s.', $network, mb_strtolower($post->type->label())),
            ),
        };

        if ($early instanceof PublishResult) {
            return $this->finish($post, $early);
        }

        $issues = $publisher->validate($post);

        if ($issues !== []) {
            return $this->finish($post, PublishResult::failed(implode(' ', $issues)));
        }

        try {
            $result = $publisher->publish($post);
        } catch (Throwable $exception) {
            report($exception);
            $result = PublishResult::failed('Error inesperado al publicar. Se registró para revisarlo.', retryable: true);
        }

        return $this->finish($post, $result);
    }

    private function finish(Post $post, PublishResult $result): PublishResult
    {
        match ($result->outcome) {
            PublishOutcome::Published => $post->forceFill([
                'status' => PostStatus::Published,
                'external_id' => $result->externalId,
                'external_url' => $result->url,
                'published_at' => Date::now(),
                'last_error' => null,
            ]),
            PublishOutcome::Failed => $post->forceFill([
                'status' => PostStatus::Failed,
                'last_error' => $result->message,
            ]),
            PublishOutcome::NeedsManualAction => $post->forceFill([
                'status' => PostStatus::ManualActionRequired,
                'last_error' => $result->message,
            ]),
        };

        $post->save();

        return $result;
    }
}
