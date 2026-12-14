<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Models\Brand;
use App\Models\Post;
use App\Models\User;
use Filament\Facades\Filament;

final class PostPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, Post $post): bool
    {
        return $user->roleIn($post->brand) instanceof BrandRole;
    }

    public function create(User $user): bool
    {
        $brand = Filament::getTenant();

        return $brand instanceof Brand && $user->roleIn($brand)?->canEditPosts() === true;
    }

    public function update(User $user, Post $post): bool
    {
        return $post->status->isEditable() && $this->canEdit($user, $post);
    }

    /** Mover de fecha (calendario): quien edita, mientras la publicación no esté publicándose ni publicada. */
    public function reschedule(User $user, Post $post): bool
    {
        return $post->status->canReschedule() && $this->canEdit($user, $post);
    }

    public function delete(User $user, Post $post): bool
    {
        return ! in_array($post->status, [PostStatus::Publishing, PostStatus::Published], true)
            && $this->canEdit($user, $post);
    }

    /**
     * Quién puede mover la publicación al estado `$to`.
     * Que la transición exista lo revisa TransitionPost; aquí solo va el permiso por rol.
     */
    public function transition(User $user, Post $post, PostStatus $to): bool
    {
        $role = $user->roleIn($post->brand);

        if (! $role instanceof BrandRole || $to->isSystemManaged()) {
            return false;
        }

        return match ($to) {
            // Aprobar: el cliente lo que está en revisión; quien administra también puede saltarse la revisión.
            PostStatus::Approved => $role->canApprovePosts()
                && ($post->status === PostStatus::InReview || $role->canManageBrand()),
            // Volver a borrador: el cliente solo para pedir cambios a algo en revisión.
            PostStatus::Draft => $role->canEditPosts() || $post->status === PostStatus::InReview,
            // Publicada a mano: solo desde "pendiente de acción manual" (lo demás lo hace el sistema).
            PostStatus::Published => $role->canEditPosts() && $post->status === PostStatus::ManualActionRequired,
            default => $role->canEditPosts(),
        };
    }

    private function canEdit(User $user, Post $post): bool
    {
        return $user->roleIn($post->brand)?->canEditPosts() === true;
    }
}
