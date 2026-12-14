<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Estados de una publicación y transiciones permitidas.
 *
 * borrador → en revisión → aprobado → programado → publicando → publicado,
 * fallido o pendiente de acción manual. Quién puede mover cada paso lo decide PostPolicy.
 */
enum PostStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Scheduled = 'scheduled';

    /** Tomada por el proceso de publicación: nadie más la toca (idempotencia). */
    case Publishing = 'publishing';

    case Published = 'published';
    case Failed = 'failed';

    /** La red no permite publicarla sola (modo asistido) o necesita un paso manual. */
    case ManualActionRequired = 'manual_action_required';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::InReview => 'En revisión',
            self::Approved => 'Aprobada',
            self::Scheduled => 'Programada',
            self::Publishing => 'Publicando',
            self::Published => 'Publicada',
            self::Failed => 'Fallida',
            self::ManualActionRequired => 'Pendiente de acción manual',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::InReview, self::Approved],
            self::InReview => [self::Approved, self::Draft],
            self::Approved => [self::Scheduled, self::Draft],
            self::Scheduled => [self::Publishing, self::Draft],
            // Publicando → programada: el sistema deja la publicación esperando un reintento.
            self::Publishing => [self::Published, self::Failed, self::ManualActionRequired, self::Scheduled],
            self::Failed => [self::Scheduled, self::Draft],
            self::ManualActionRequired => [self::Published, self::Draft],
            self::Published => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Solo el borrador se edita; para cambiar algo aprobado o programado se vuelve a borrador. */
    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /** Se puede cambiar la fecha sin pasar por borrador: aún no se publica ni está en manos del sistema. */
    public function canReschedule(): bool
    {
        return in_array($this, [self::Draft, self::Approved, self::Scheduled], true);
    }

    /** Estados que solo mueve el sistema, nunca una persona. */
    public function isSystemManaged(): bool
    {
        return in_array($this, [self::Publishing, self::Failed], true);
    }
}
