<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\SocialAccount;
use App\Models\User;
use Filament\Facades\Filament;

final class SocialAccountPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, SocialAccount $account): bool
    {
        return $user->roleIn($account->brand) instanceof BrandRole;
    }

    /** Conectar cuentas: solo quien administra la marca actual. */
    public function create(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand)?->canManageBrand() === true;
    }

    public function update(User $user, SocialAccount $account): bool
    {
        return $user->roleIn($account->brand)?->canManageBrand() === true;
    }

    public function delete(User $user, SocialAccount $account): bool
    {
        return $this->update($user, $account);
    }
}
