<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Actions\Media\ValidatePostMedia;
use App\Enums\PostStatus;
use App\Exceptions\InvalidPostTransition;
use App\Models\Post;

/**
 * Cambia el estado de una publicación respetando la máquina de estados.
 * No autoriza: quien la llama revisa antes PostPolicy::transition().
 */
final readonly class TransitionPost
{
    public function __construct(private ValidatePostMedia $validateMedia, private ValidatePostText $validateText) {}

    public function handle(Post $post, PostStatus $to): Post
    {
        if (! $post->status->canTransitionTo($to)) {
            throw InvalidPostTransition::between($post->status, $to);
        }

        if ($to === PostStatus::Scheduled) {
            throw_if($post->social_account_id === null, InvalidPostTransition::missingAccount());
            throw_if($post->scheduled_at === null, InvalidPostTransition::missingSchedule());

            $textIssues = $this->validateText->handle($post);

            if ($textIssues !== []) {
                throw InvalidPostTransition::invalidText($textIssues);
            }

            $issues = $this->validateMedia->handle($post);

            if ($issues !== []) {
                throw InvalidPostTransition::invalidMedia($issues);
            }
        }

        $post->status = $to;

        if ($to === PostStatus::Draft) {
            $post->last_error = null;
        }

        $post->save();

        return $post;
    }
}
