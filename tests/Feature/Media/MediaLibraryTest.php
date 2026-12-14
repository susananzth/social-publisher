<?php

declare(strict_types=1);

use App\Actions\Media\AddMediaToLibrary;
use App\Enums\BrandRole;
use App\Enums\MediaStatus;
use App\Filament\Resources\MediaAssets\Pages\ManageMediaAssets;
use App\Jobs\ProcessMediaAssetJob;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Storage::fake(MediaAsset::DISK);
});

/**
 * @return array{User, Brand}
 */
function libraryMember(BrandRole $role): array
{
    $user = User::factory()->create();
    $brand = Brand::factory()->withMember($user, $role)->create();
    test()->actingAs($user);
    Filament::setTenant($brand);
    Filament::setCurrentPanel('app');
    Filament::getCurrentOrDefaultPanel()->bootTenancy();

    return [$user, $brand];
}

it('el modelo calcula proporción y duración', function (): void {
    $asset = MediaAsset::factory()->video(12)->make();

    expect($asset->aspectRatio())->toBe(1080 / 1920)
        ->and($asset->durationSeconds())->toBe(12.0)
        ->and(MediaAsset::factory()->processing()->make())
        ->aspectRatio()->toBeNull()
        ->durationSeconds()->toBeNull();
});

it('los archivos de una publicación salen en su orden', function (): void {
    $post = Post::factory()->create();
    [$first, $second] = MediaAsset::factory()->count(2)->create(['brand_id' => $post->brand_id]);
    $post->media()->attach([$second->id => ['position' => 1], $first->id => ['position' => 0]]);

    expect($post->media->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and($first->posts->pluck('id')->all())->toBe([$post->id])
        ->and($first->brand->is($post->brand))->toBeTrue();
});

it('al borrar un archivo se borran también del bucket el original y la miniatura', function (): void {
    $asset = MediaAsset::factory()->create(['thumbnail_path' => 'brands/1/thumbs/t.jpg']);
    Storage::disk(MediaAsset::DISK)->put($asset->path, 'x');
    Storage::disk(MediaAsset::DISK)->put('brands/1/thumbs/t.jpg', 'x');

    $asset->delete();

    Storage::disk(MediaAsset::DISK)->assertMissing([$asset->path, 'brands/1/thumbs/t.jpg']);
});

it('al borrar una marca se borra su carpeta del bucket, aunque tenga publicaciones con archivos', function (): void {
    $post = Post::factory()->withMedia(MediaAsset::factory())->create();
    $brand = $post->brand;
    $other = MediaAsset::factory()->create();
    Storage::disk(MediaAsset::DISK)->put($post->media->first()?->path ?? '', 'x');
    Storage::disk(MediaAsset::DISK)->put($other->path, 'x');

    $brand->delete();

    expect(MediaAsset::query()->where('brand_id', $brand->id)->exists())->toBeFalse();
    Storage::disk(MediaAsset::DISK)->assertMissing(MediaAsset::directoryFor($brand));
    Storage::disk(MediaAsset::DISK)->assertExists($other->path);
});

it('la base no deja borrar un archivo que usa una publicación', function (): void {
    $post = Post::factory()->withMedia(MediaAsset::factory())->create();

    $post->media->first()?->delete();
})->throws(Illuminate\Database\QueryException::class);

it('registra las subidas y las manda a procesar', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    $brand = Brand::factory()->create();

    $assets = resolve(AddMediaToLibrary::class)->handle($brand, $user, [
        'brands/1/uploads/a.tmp' => 'Foto de verano.jpg',
        'brands/1/uploads/b.tmp' => str_repeat('n', 300).'.mp4',
    ]);

    expect($assets)->toHaveCount(2)
        ->and($assets[0])
        ->status->toBe(MediaStatus::Processing)
        ->original_name->toBe('Foto de verano.jpg')
        ->uploaded_by->toBe($user->id)
        ->brand_id->toBe($brand->id)
        ->and($assets[0]->uploader?->is($user))->toBeTrue()
        ->and(mb_strlen($assets[1]->original_name))->toBe(255);

    Queue::assertPushed(ProcessMediaAssetJob::class, 2);
});

it('registra subidas sin autor (por ejemplo, desde un proceso)', function (): void {
    Queue::fake();

    $assets = resolve(AddMediaToLibrary::class)->handle(Brand::factory()->create(), null, ['brands/1/uploads/a' => 'a.jpg']);

    expect($assets[0]->uploaded_by)->toBeNull();
});

it('cada rol ve la biblioteca; solo admin y editor suben y borran', function (BrandRole $role, bool $canEdit): void {
    [$user, $brand] = libraryMember($role);
    $asset = MediaAsset::factory()->create(['brand_id' => $brand->id]);

    $this->get("/{$brand->slug}/biblioteca")->assertOk();

    expect($user->can('view', $asset))->toBeTrue()
        ->and($user->can('create', MediaAsset::class))->toBe($canEdit)
        ->and($user->can('delete', $asset))->toBe($canEdit);
})->with([
    'admin' => [BrandRole::Admin, true],
    'editor' => [BrandRole::Editor, true],
    'cliente' => [BrandRole::Client, false],
]);

it('nadie ve ni borra archivos de otra marca', function (): void {
    // Antes de elegir la marca: Filament asigna a la marca actual lo que se crea después.
    $foreign = MediaAsset::factory()->create();
    [$user] = libraryMember(BrandRole::Admin);

    expect($user->can('view', $foreign))->toBeFalse()
        ->and($user->can('delete', $foreign))->toBeFalse();

    livewire(ManageMediaAssets::class)->assertCountTableRecords(0);
});

it('no se borra un archivo en uso', function (): void {
    [$user, $brand] = libraryMember(BrandRole::Admin);
    $post = Post::factory()->withMedia(MediaAsset::factory())->create(['brand_id' => $brand->id]);
    $asset = $post->media->first();

    expect($user->can('delete', $asset))->toBeFalse();
});

it('quien no es miembro de la marca actual no sube', function (): void {
    $brand = Brand::factory()->create();
    Filament::setTenant($brand, isQuiet: true);

    expect(User::factory()->create()->can('create', MediaAsset::class))->toBeFalse();
});

it('usa el dato "en uso" que ya trae la consulta', function (): void {
    [$user, $brand] = libraryMember(BrandRole::Admin);
    $asset = MediaAsset::factory()->create(['brand_id' => $brand->id]);
    $asset->setAttribute('posts_exists', true);

    expect($user->can('delete', $asset))->toBeFalse();
});

it('sin marca elegida nadie sube', function (): void {
    $user = User::factory()->create();

    expect($user->can('create', MediaAsset::class))->toBeFalse();
});

it('la lista muestra los archivos de la marca y los borra', function (): void {
    [, $brand] = libraryMember(BrandRole::Editor);
    $ready = MediaAsset::factory()->video(75)->create(['brand_id' => $brand->id]);
    $failed = MediaAsset::factory()->create(['brand_id' => $brand->id, 'status' => MediaStatus::Failed, 'error' => 'No se pudo leer el archivo.']);

    livewire(ManageMediaAssets::class)
        ->assertCanSeeTableRecords([$ready, $failed])
        ->assertSee(['01:15', '1080 × 1920', 'No se pudo leer el archivo.', 'Listo', 'Con error'])
        ->assertActionVisible(TestAction::make('open')->table($ready))
        ->assertActionHidden(TestAction::make('open')->table($failed))
        ->callAction(TestAction::make(DeleteAction::class)->table($failed));

    expect(MediaAsset::query()->find($failed->id))->toBeNull();
});

it('el enlace para ver el archivo es una URL firmada', function (): void {
    [, $brand] = libraryMember(BrandRole::Client);
    $asset = MediaAsset::factory()->create(['brand_id' => $brand->id]);

    livewire(ManageMediaAssets::class)
        ->assertActionHasUrl(TestAction::make('open')->table($asset), Storage::disk(MediaAsset::DISK)->temporaryUrl($asset->path, now()->addMinutes(30)));
});

it('filtra por tipo y por estado', function (): void {
    [, $brand] = libraryMember(BrandRole::Editor);
    $photo = MediaAsset::factory()->create(['brand_id' => $brand->id]);
    $video = MediaAsset::factory()->video()->create(['brand_id' => $brand->id]);
    $processing = MediaAsset::factory()->processing()->create(['brand_id' => $brand->id]);

    livewire(ManageMediaAssets::class)
        ->filterTable('kind', 'video')
        ->assertCanSeeTableRecords([$video])
        ->assertCanNotSeeTableRecords([$photo, $processing])
        ->resetTableFilters()
        ->filterTable('status', 'processing')
        ->assertCanSeeTableRecords([$processing])
        ->assertCanNotSeeTableRecords([$photo, $video]);
});

it('sube archivos a la carpeta de la marca y los agrega a la biblioteca', function (): void {
    Queue::fake();
    [$user, $brand] = libraryMember(BrandRole::Editor);

    livewire(ManageMediaAssets::class)
        ->callAction('upload', data: ['files' => [UploadedFile::fake()->image('playa.jpg', 1080, 1080)]])
        ->assertHasNoFormErrors()
        ->assertNotified('Se agregó 1 archivo; se está procesando.');

    $asset = MediaAsset::query()->sole();
    expect($asset)
        ->brand_id->toBe($brand->id)
        ->uploaded_by->toBe($user->id)
        ->original_name->toBe('playa.jpg')
        ->status->toBe(MediaStatus::Processing)
        ->path->toStartWith("brands/{$brand->id}/uploads/");

    Storage::disk(MediaAsset::DISK)->assertExists($asset->path);
    Queue::assertPushed(ProcessMediaAssetJob::class);
});

it('el cliente no ve el botón de subir', function (): void {
    libraryMember(BrandRole::Client);

    livewire(ManageMediaAssets::class)->assertActionHidden('upload');
});
