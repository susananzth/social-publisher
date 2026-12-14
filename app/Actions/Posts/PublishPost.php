<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Enums\PostStatus;
use App\Enums\PublishMode;
use App\Enums\PublishOutcome;
use App\Models\Post;
use App\Models\PostAttempt;
use App\Notifications\PostNeedsAttention;
use App\Services\Publishing\PublisherRegistry;
use App\Services\Publishing\PublishResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Publica una publicación programada con el conector de su red.
 *
 * Idempotente: primero "toma" la publicación pasándola de programada a publicando en una sola
 * sentencia; si otro proceso ya la tomó, no hace nada y devuelve null.
 *
 * Cada intento queda en `post_attempts`. Un fallo reintentable vuelve a dejarla programada con una
 * espera (config/publishing.php); al agotar los intentos, o ante un fallo definitivo, queda fallida
 * y se avisa por correo. Lo que requiere acción manual también avisa.
 */
final readonly class PublishPost
{
    public function __construct(private PublisherRegistry $publishers) {}

    public function handle(Post $post): ?PublishResult
    {
        $claimed = Post::query()
            ->whereKey($post->id)
            ->where('status', PostStatus::Scheduled)
            ->update([
                'status' => PostStatus::Publishing,
                'attempts' => DB::raw('attempts + 1'),
                'next_attempt_at' => null,
            ]);

        if ($claimed === 0) {
            return null;
        }

        $startedAt = CarbonImmutable::now();
        $post->refresh();
        $account = $post->socialAccount;

        if ($account === null) {
            return $this->finish($post, PublishResult::failed('La cuenta de la publicación ya no está conectada.'), $startedAt);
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
            return $this->finish($post, $early, $startedAt);
        }

        $issues = $publisher->validate($post);

        if ($issues !== []) {
            return $this->finish($post, PublishResult::failed(implode(' ', $issues)), $startedAt);
        }

        try {
            $result = $publisher->publish($post);
        } catch (Throwable $exception) {
            report($exception);
            $result = PublishResult::failed('Error inesperado al publicar. Se registró para revisarlo.', retryable: true);
        }

        return $this->finish($post, $result, $startedAt);
    }

    private function finish(Post $post, PublishResult $result, CarbonImmutable $startedAt): PublishResult
    {
        $post->publishAttempts()->save(new PostAttempt([
            'number' => $post->attempts,
            'outcome' => $result->outcome,
            'message' => $result->message,
            'retryable' => $result->retryable,
            'started_at' => $startedAt,
            'finished_at' => CarbonImmutable::now(),
        ]));

        $retry = $result->outcome === PublishOutcome::Failed
            && $result->retryable
            && $post->attempts < config()->integer('publishing.max_attempts');

        match (true) {
            $result->outcome === PublishOutcome::Published => $post->forceFill([
                'status' => PostStatus::Published,
                'external_id' => $result->externalId,
                'external_url' => $result->url,
                'published_at' => Date::now(),
                'last_error' => null,
            ]),
            $retry => $post->forceFill([
                'status' => PostStatus::Scheduled,
                'next_attempt_at' => CarbonImmutable::now()->addSeconds($this->backoff($post->attempts)),
                'last_error' => $result->message,
            ]),
            $result->outcome === PublishOutcome::Failed => $post->forceFill([
                'status' => PostStatus::Failed,
                'last_error' => $result->message,
            ]),
            default => $post->forceFill([
                'status' => PostStatus::ManualActionRequired,
                'last_error' => $result->message,
            ]),
        };

        $post->save();

        if (! $retry && $result->outcome !== PublishOutcome::Published) {
            PostNeedsAttention::send($post);
        }

        return $result;
    }

    /** Espera, en segundos, tras el intento `$attempt` (1, 2, 3…); el último valor se repite. */
    private function backoff(int $attempt): int
    {
        /** @var list<int> $steps */
        $steps = config('publishing.backoff');

        return $steps[min($attempt, count($steps)) - 1];
    }
}
