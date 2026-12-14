<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\HashtagGroup;
use App\Models\User;
use Filament\Facades\Filament;

/** Grupos de hashtags: todos los miembros los ven; admin y editor los gestionan. */
final class HashtagGroupPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, HashtagGroup $group): bool
    {
        return $user->roleIn($group->brand) instanceof BrandRole;
    }

    public function create(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand)?->canEditPosts() === true;
    }

    public function update(User $user, HashtagGroup $group): bool
    {
        return $user->roleIn($group->brand)?->canEditPosts() === true;
    }

    public function delete(User $user, HashtagGroup $group): bool
    {
        return $this->update($user, $group);
    }
}
