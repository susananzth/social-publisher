<?php

declare(strict_types=1);

use App\Actions\Posts\SyncPostMedia;
use App\Enums\BrandRole;
use App\Enums\Network;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

/**
 * @return array{User, Brand}
 */
function editorMember(BrandRole $role = BrandRole::Editor): array
{
    $user = User::factory()->create();
    $brand = Brand::factory()->withMember($user, $role)->create();
    test()->actingAs($user);
    Filament::setCurrentPanel('app');
    Filament::setTenant($brand);
    Filament::getCurrentOrDefaultPanel()->bootTenancy();

    return [$user, $brand];
}

it('crea un borrador con cuenta, texto y archivos en orden', function (): void {
    [$user, $brand] = editorMember();
    $account = SocialAccount::factory()->create(['brand_id' => $brand->id]);
    [$a, $b] = MediaAsset::factory()->count(2)->create(['brand_id' => $brand->id]);

    livewire(CreatePost::class)
        ->fillForm([
            'social_account_id' => $account->id,
            'type' => PostType::Carousel->value,
            'caption' => 'Hola mundo',
            'media' => [['asset' => $b->id], ['asset' => $a->id]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->sole();
    expect($post->brand_id)->toBe($brand->id)
        ->and($post->created_by)->toBe($user->id)
        ->and($post->status)->toBe(PostStatus::Draft)
        ->and($post->media->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('edita el texto y cambia el orden de los archivos', function (): void {
    [, $brand] = editorMember();
    [$a, $b] = MediaAsset::factory()->count(2)->create(['brand_id' => $brand->id]);
    $post = Post::factory()->create(['brand_id' => $brand->id])->load('media');
    $post->media()->attach([$a->id => ['position' => 0], $b->id => ['position' => 1]]);

    livewire(EditPost::class, ['record' => $post->getKey()])
        ->assertFormSet(fn (array $state): bool => array_column($state['media'], 'asset') === [$a->id, $b->id])
        ->fillForm(['caption' => 'Nuevo', 'media' => [['asset' => $b->id], ['asset' => $a->id]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($post->refresh()->caption)->toBe('Nuevo')
        ->and($post->media->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('no ofrece ni guarda archivos de otra marca', function (): void {
    $foreign = MediaAsset::factory()->create();
    [, $brand] = editorMember();
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    resolve(SyncPostMedia::class)->handle($post, [$foreign->id]);

    expect($post->media()->count())->toBe(0);
});

it('la lista solo muestra las publicaciones de la marca', function (): void {
    $other = Post::factory()->create();
    [, $brand] = editorMember();
    $mine = Post::factory()->create(['brand_id' => $brand->id]);

    livewire(ListPosts::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('el cliente ve la publicación pero no la guarda ni la crea', function (): void {
    [, $brand] = editorMember(BrandRole::Client);
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    livewire(CreatePost::class)->assertForbidden();
    livewire(EditPost::class, ['record' => $post->getKey()])
        ->fillForm(['caption' => 'Cambio'])
        ->call('save')
        ->assertForbidden();
    expect($post->refresh()->caption)->not->toBe('Cambio');
});

it('manda a revisión y avisa si no se puede programar', function (): void {
    [, $brand] = editorMember(BrandRole::Admin);
    $post = Post::factory()->create(['brand_id' => $brand->id]);

    livewire(EditPost::class, ['record' => $post->getKey()])
        ->callAction('review')
        ->assertNotified();
    expect($post->refresh()->status)->toBe(PostStatus::InReview);

    livewire(EditPost::class, ['record' => $post->getKey()])
        ->callAction('approve');
    expect($post->refresh()->status)->toBe(PostStatus::Approved);

    livewire(EditPost::class, ['record' => $post->getKey()])
        ->callAction('schedule')
        ->assertNotified('Elige la cuenta donde se publicará antes de programarla.');
    expect($post->refresh()->status)->toBe(PostStatus::Approved);
});

it('muestra cuántos caracteres y hashtags lleva el texto según la red', function (): void {
    [, $brand] = editorMember();
    $account = SocialAccount::factory()->create(['brand_id' => $brand->id, 'network' => Network::Instagram]);

    livewire(CreatePost::class)
        ->fillForm(['social_account_id' => $account->id, 'type' => PostType::Feed->value, 'caption' => 'Hola #sol'])
        ->assertSeeText('9 / 2.200 caracteres · 1 / 30 hashtags')
        ->fillForm(['type' => PostType::Story->value])
        ->assertFormFieldHidden('caption');
});

it('la vista previa muestra la cuenta, el texto y los archivos elegidos', function (): void {
    [, $brand] = editorMember();
    $account = SocialAccount::factory()->create(['brand_id' => $brand->id, 'network' => Network::Instagram, 'username' => 'mimarca']);
    $asset = MediaAsset::factory()->create(['brand_id' => $brand->id]);

    livewire(CreatePost::class)
        ->assertSeeText('Elige una cuenta para ver cómo se verá la publicación.')
        ->fillForm([
            'social_account_id' => $account->id,
            'type' => PostType::Carousel->value,
            'caption' => 'Mi texto',
            'media' => [['asset' => $asset->id], ['asset' => $asset->id]],
        ])
        ->assertSeeText(['mimarca', 'Instagram · Carrusel', 'Mi texto']);
});
