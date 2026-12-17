<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\Membership;
use App\Models\User;
use Filament\Facades\Filament;

/** Quien es miembro ve al equipo; solo quien administra la marca lo cambia. */
final class MembershipPolicy
{
    public function viewAny(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand) instanceof BrandRole;
    }

    public function view(User $user, Membership $membership): bool
    {
        return Membership::query()
            ->where('brand_id', $membership->brand_id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public function create(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand)?->canManageBrand() === true;
    }

    public function update(User $user, Membership $membership): bool
    {
        return $this->manages($user, $membership);
    }

    /** No se quita a la última persona administradora: la marca quedaría sin quien la gestione. */
    public function delete(User $user, Membership $membership): bool
    {
        return $this->manages($user, $membership) && ! $membership->isLastAdmin();
    }

    private function manages(User $user, Membership $membership): bool
    {
        return Membership::query()
            ->where('brand_id', $membership->brand_id)
            ->where('user_id', $user->id)
            ->where('role', BrandRole::Admin)
            ->exists();
    }
}
