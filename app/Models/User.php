<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /**
     * Sin registro público: solo entra quien tiene una cuenta creada.
     * Los permisos por marca llegan con la tenancy (paso 1.2).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /** Acceso a Horizon y Pulse. */
    public function isPlatformAdmin(): bool
    {
        /** @var list<string> $admins */
        $admins = config('social.admin_emails', []);

        return in_array(mb_strtolower($this->email), array_map(mb_strtolower(...), $admins), true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
