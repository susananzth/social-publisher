<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\User;
use Filament\Facades\Filament;

/** Biblioteca de medios: todos los miembros la ven; admin y editor suben y borran. */
final class MediaAssetPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, MediaAsset $asset): bool
    {
        return $user->roleIn($asset->brand) instanceof BrandRole;
    }

    public function create(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand)?->canEditPosts() === true;
    }

    /** Un archivo que usa alguna publicación no se borra (se quitaría de ella sin aviso). */
    public function delete(User $user, MediaAsset $asset): bool
    {
        $inUse = $asset->posts_exists ?? $asset->posts()->exists();

        return $user->roleIn($asset->brand)?->canEditPosts() === true && ! $inUse;
    }
}
