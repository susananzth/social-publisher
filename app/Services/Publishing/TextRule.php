<?php

declare(strict_types=1);

namespace App\Services\Publishing;

/** Qué admite una red en el texto de un tipo de publicación. */
final readonly class TextRule
{
    public function __construct(
        /** La red publica texto con este tipo (las historias, por ejemplo, no). */
        public bool $allowed = true,
        public ?int $maxCharacters = null,
        public ?int $maxHashtags = null,
    ) {}

    /** Cantidad de hashtags escritos en el texto. */
    public static function countHashtags(?string $text): int
    {
        return (int) preg_match_all('/(?<![\p{L}\p{N}_])#[\p{L}\p{N}_]+/u', (string) $text);
    }

    /**
     * Problemas del texto contra esta regla, en frases para el usuario.
     *
     * @return list<string>
     */
    public function issues(?string $text, string $where): array
    {
        $text = (string) $text;
        $issues = [];

        if (! $this->allowed) {
            return mb_trim($text) === '' ? [] : [sprintf('%s no admite texto: quítalo o cambia el tipo de publicación.', $where)];
        }

        if ($this->maxCharacters !== null && mb_strlen($text) > $this->maxCharacters) {
            $issues[] = sprintf('%s admite hasta %s caracteres y el texto tiene %s.', $where, number_format($this->maxCharacters, 0, ',', '.'), number_format(mb_strlen($text), 0, ',', '.'));
        }

        if ($this->maxHashtags !== null && self::countHashtags($text) > $this->maxHashtags) {
            $issues[] = sprintf('%s admite hasta %d hashtags y el texto tiene %d.', $where, $this->maxHashtags, self::countHashtags($text));
        }

        return $issues;
    }
}
