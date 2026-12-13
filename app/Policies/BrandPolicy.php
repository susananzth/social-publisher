<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Enums\Edition;
use App\Models\Brand;
use App\Models\User;

final class BrandPolicy
{
    public function view(User $user, Brand $brand): bool
    {
        return $user->roleIn($brand) instanceof BrandRole;
    }

    /**
     * Agencia: solo la administración de la plataforma crea marcas.
     * Personal: la primera persona crea la única marca; después ya no se pueden crear más.
     */
    public function create(User $user): bool
    {
        if (Edition::current()->allowsManyBrands()) {
            return $user->isPlatformAdmin();
        }

        return Brand::query()->doesntExist();
    }

    public function update(User $user, Brand $brand): bool
    {
        return $user->roleIn($brand)?->canManageBrand() === true;
    }

    public function delete(User $user, Brand $brand): bool
    {
        return $this->update($user, $brand) && Edition::current()->allowsManyBrands();
    }
}
