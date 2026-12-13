<?php

declare(strict_types=1);

namespace App\Enums;

/** Rol de un usuario dentro de una marca. */
enum BrandRole: string
{
    /** Gestiona la marca, sus miembros y sus cuentas. */
    case Admin = 'admin';

    /** Crea, edita y programa publicaciones. */
    case Editor = 'editor';

    /** Cliente: revisa y aprueba lo que se va a publicar. */
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Editor => 'Editor',
            self::Client => 'Cliente aprobador',
        };
    }

    public function canManageBrand(): bool
    {
        return $this === self::Admin;
    }

    public function canEditPosts(): bool
    {
        return $this !== self::Client;
    }

    public function canApprovePosts(): bool
    {
        return $this !== self::Editor;
    }
}
