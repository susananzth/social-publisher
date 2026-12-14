<?php

declare(strict_types=1);

namespace App\Actions\Posts;

/** Deja una lista de hashtags limpia: sin "#", sin espacios ni signos, sin repetidos. */
final readonly class NormalizeHashtags
{
    /**
     * @param  iterable<mixed>  $tags  Lo que escribió la persona ("#Verano", "mi playa", "verano"…).
     * @return list<string>
     */
    public function handle(iterable $tags): array
    {
        $clean = [];

        foreach ($tags as $tag) {
            if (! is_string($tag)) {
                continue;
            }

            // "#mi playa" se junta como "miplaya": un hashtag no lleva espacios.
            $word = (string) preg_replace('/[^\p{L}\p{N}_]/u', '', $tag);

            if ($word !== '') {
                // Mayúsculas y minúsculas cuentan como el mismo hashtag; se conserva la primera escritura.
                $clean[mb_strtolower($word)] ??= $word;
            }
        }

        return array_values($clean);
    }
}
