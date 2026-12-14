<?php

declare(strict_types=1);

use App\Enums\PostStatus;
use App\Enums\PublishOutcome;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\RelationManagers\AttemptsRelationManager;
use App\Models\Post;
use App\Models\PostAttempt;

use function Pest\Livewire\livewire;

function postWithAttempts(int $brandId): Post
{
    $post = Post::factory()->forAccount()->create(['brand_id' => $brandId, 'status' => PostStatus::Failed, 'attempts' => 2]);
    $post->publishAttempts()->save(new PostAttempt([
        'number' => 1, 'outcome' => PublishOutcome::Failed, 'message' => 'Red caída.', 'retryable' => true,
        'started_at' => now()->subMinutes(5), 'finished_at' => now()->subMinutes(5),
    ]));
    $post->publishAttempts()->save(new PostAttempt([
        'number' => 2, 'outcome' => PublishOutcome::Failed, 'message' => 'Contenido rechazado.', 'retryable' => false,
        'started_at' => now(), 'finished_at' => now(),
    ]));

    return $post;
}

it('muestra los intentos de la publicación, el más reciente primero', function (): void {
    [, $brand] = editorMember();
    $post = postWithAttempts($brand->id);

    livewire(AttemptsRelationManager::class, ['ownerRecord' => $post, 'pageClass' => EditPost::class])
        ->assertCanSeeTableRecords($post->publishAttempts()->orderByDesc('number')->get(), inOrder: true)
        ->assertSee('Contenido rechazado.');
});

it('solo aparece en publicaciones que ya se intentaron publicar', function (): void {
    [, $brand] = editorMember();
    $tried = postWithAttempts($brand->id);
    $draft = Post::factory()->forAccount()->create(['brand_id' => $brand->id]);

    expect(AttemptsRelationManager::canViewForRecord($tried, EditPost::class))->toBeTrue()
        ->and(AttemptsRelationManager::canViewForRecord($draft, EditPost::class))->toBeFalse();
});
