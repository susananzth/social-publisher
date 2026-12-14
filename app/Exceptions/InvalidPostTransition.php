<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\PostStatus;
use DomainException;

/** Se intentó mover una publicación a un estado que no corresponde. */
final class InvalidPostTransition extends DomainException
{
    public static function between(PostStatus $from, PostStatus $to): self
    {
        return new self(sprintf('Una publicación %s no puede pasar a %s.', mb_strtolower($from->label()), mb_strtolower($to->label())));
    }

    public static function missingAccount(): self
    {
        return new self('Elige la cuenta donde se publicará antes de programarla.');
    }

    public static function missingSchedule(): self
    {
        return new self('Elige la fecha y hora de publicación antes de programarla.');
    }

    /**
     * @param  non-empty-list<string>  $issues
     */
    public static function invalidMedia(array $issues): self
    {
        return new self('Revisa los archivos antes de programarla: '.implode(' ', $issues));
    }

    /**
     * @param  non-empty-list<string>  $issues
     */
    public static function invalidText(array $issues): self
    {
        return new self('Revisa el texto antes de programarla: '.implode(' ', $issues));
    }
}
