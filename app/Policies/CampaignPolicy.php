<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\User;
use Filament\Facades\Filament;

/** Campañas: todos los miembros las ven; admin y editor las gestionan. */
final class CampaignPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return $user->roleIn($campaign->brand) instanceof BrandRole;
    }

    public function create(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand)?->canEditPosts() === true;
    }

    public function update(User $user, Campaign $campaign): bool
    {
        return $user->roleIn($campaign->brand)?->canEditPosts() === true;
    }

    public function delete(User $user, Campaign $campaign): bool
    {
        return $this->update($user, $campaign);
    }
}
