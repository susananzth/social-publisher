<?php

declare(strict_types=1);

use App\Actions\Posts\TransitionPost;
use App\Enums\PostStatus;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\RelationManagers\StatusChangesRelationManager;
use App\Models\Post;

use function Pest\Livewire\livewire;

it('anota la creación y cada cambio de estado con quién lo hizo', function (): void {
    [$user, $brand] = editorMember();
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    resolve(TransitionPost::class)->handle($post, PostStatus::InReview);
    auth()->logout();
    $post->status = PostStatus::Approved;
    $post->save();
    $post->caption = 'Otro texto';
    $post->save();

    $changes = $post->statusChanges()->get();
    expect($changes)->toHaveCount(3)
        ->and($changes[0]->from_status)->toBeNull()
        ->and($changes[0]->to_status)->toBe(PostStatus::Draft)
        ->and($changes[1]->from_status)->toBe(PostStatus::Draft)
        ->and($changes[1]->to_status)->toBe(PostStatus::InReview)
        ->and($changes[1]->user_id)->toBe($user->id)
        ->and($changes[2]->to_status)->toBe(PostStatus::Approved)
        ->and($changes[2]->user_id)->toBeNull();
});

it('muestra el historial de la publicación, el más reciente primero', function (): void {
    [$user, $brand] = editorMember();
    $post = Post::factory()->create(['brand_id' => $brand->id]);
    resolve(TransitionPost::class)->handle($post, PostStatus::InReview);

    livewire(StatusChangesRelationManager::class, ['ownerRecord' => $post, 'pageClass' => EditPost::class])
        ->assertCanSeeTableRecords($post->statusChanges()->orderByDesc('id')->get(), inOrder: true)
        ->assertSee('En revisión')
        ->assertSee($user->name);
});
