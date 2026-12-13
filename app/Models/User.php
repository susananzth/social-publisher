<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BrandRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable implements FilamentUser, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /**
     * Sin registro público: solo entra quien tiene una cuenta creada.
     * Lo que ve dentro depende de sus marcas (tenancy) y su rol en cada una.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /**
     * @return BelongsToMany<Brand, $this, Membership, 'membership'>
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return Collection<int, Brand>
     */
    public function getTenants(Panel $panel): Collection
    {
        return $this->brands()->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Brand && $this->roleIn($tenant) instanceof BrandRole;
    }

    /** Rol del usuario en la marca, o null si no es miembro. */
    public function roleIn(Brand $brand): ?BrandRole
    {
        return Membership::query()
            ->where('brand_id', $brand->id)
            ->where('user_id', $this->id)
            ->first()
            ?->role;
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
