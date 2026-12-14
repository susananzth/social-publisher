<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Post;
use App\Services\Publishing\TextRequirements;

/**
 * Revisa el texto de una publicación contra los límites de su red y tipo.
 * Devuelve los problemas en frases para el usuario (vacío si todo está bien).
 */
final readonly class ValidatePostText
{
    public function __construct(private TextRequirements $requirements) {}

    /**
     * @return list<string>
     */
    public function handle(Post $post): array
    {
        $account = $post->socialAccount;

        if ($account === null) {
            return [];
        }

        return $this->requirements
            ->for($account->network, $post->type)
            ->issues($post->caption, sprintf('%s (%s)', $account->network->label(), mb_strtolower($post->type->label())));
    }
}
