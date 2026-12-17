<?php

declare(strict_types=1);

use App\Actions\Media\AddMediaToLibrary;
use App\Actions\Media\PruneMedia;
use App\Enums\BrandRole;
use App\Enums\PostStatus;
use App\Exceptions\MediaQuotaExceeded;
use App\Filament\Resources\MediaAssets\Pages\ManageMediaAssets;
use App\Models\Brand;
use App\Models\MediaAsset;
use App\Models\Post;
use App\Models\User;
use App\Notifications\MediaExpiring;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Storage::fake(MediaAsset::DISK);
    config()->set('media.retention', ['published_days' => 30, 'unused_days' => 60, 'warn_days' => 7, 'orphan_hours' => 48]);
    $this->travelTo(CarbonImmutable::parse('2027-06-01 03:00:00', 'UTC'));
});

/** Un archivo con su original y su miniatura en el bucket falso. */
function storedAsset(array $attributes = []): MediaAsset
{
    $asset = MediaAsset::factory()->create(['thumbnail_path' => 'thumbs/'.uniqid().'.jpg', ...$attributes]);
    Storage::disk(MediaAsset::DISK)->put($asset->path, 'original');
    Storage::disk(MediaAsset::DISK)->put((string) $asset->thumbnail_path, 'thumb');

    return $asset;
}

function publishedPost(MediaAsset $asset, string $publishedAt): Post
{
    $post = Post::factory()->withMedia($asset)->create(['brand_id' => $asset->brand_id]);
    $post->forceFill(['status' => PostStatus::Published, 'published_at' => $publishedAt])->save();

    return $post;
}

it('borra el original 30 días después de publicar y deja la miniatura', function (): void {
    $old = storedAsset();
    publishedPost($old, '2027-05-01 10:00:00');
    $recent = storedAsset();
    publishedPost($recent, '2027-05-10 10:00:00');

    $result = resolve(PruneMedia::class)->handle();

    expect($result['pruned'])->toBe(1)
        ->and($old->refresh()->isPruned())->toBeTrue()
        ->and($old->original_pruned_at?->toDateTimeString())->toBe('2027-06-01 03:00:00')
        ->and($recent->refresh()->isPruned())->toBeFalse();
    Storage::disk(MediaAsset::DISK)->assertMissing($old->path);
    Storage::disk(MediaAsset::DISK)->assertExists((string) $old->thumbnail_path);
    Storage::disk(MediaAsset::DISK)->assertExists($recent->path);
});

it('no borra el original si otra publicación que lo usa no se ha publicado', function (PostStatus $status): void {
    $asset = storedAsset();
    publishedPost($asset, '2027-04-01 10:00:00');
    Post::factory()->withMedia($asset)->inStatus($status)->create(['brand_id' => $asset->brand_id]);

    expect(resolve(PruneMedia::class)->handle()['pruned'])->toBe(0)
        ->and($asset->refresh()->isPruned())->toBeFalse();
})->with([PostStatus::Draft, PostStatus::Scheduled, PostStatus::Failed]);

it('no vuelve a podar lo ya podado', function (): void {
    $asset = storedAsset(['original_pruned_at' => '2027-05-20 03:00:00']);
    publishedPost($asset, '2027-04-01 10:00:00');

    expect(resolve(PruneMedia::class)->handle()['pruned'])->toBe(0)
        ->and($asset->refresh()->original_pruned_at?->toDateString())->toBe('2027-05-20');
});

it('borra del todo los archivos sin usar a los 60 días', function (): void {
    $old = storedAsset(['created_at' => '2027-04-01 00:00:00']);
    $fresh = storedAsset(['created_at' => '2027-05-01 00:00:00']);
    $usedOld = storedAsset(['created_at' => '2027-03-01 00:00:00']);
    Post::factory()->withMedia($usedOld)->create(['brand_id' => $usedOld->brand_id]);

    expect(resolve(PruneMedia::class)->handle()['expired'])->toBe(1)
        ->and(MediaAsset::query()->find($old->id))->toBeNull()
        ->and(MediaAsset::query()->find($fresh->id))->not->toBeNull()
        ->and(MediaAsset::query()->find($usedOld->id))->not->toBeNull();
    Storage::disk(MediaAsset::DISK)->assertMissing([$old->path, (string) $old->thumbnail_path]);
});

it('avisa una sola vez a quien subió lo que caduca en los próximos días', function (): void {
    Notification::fake();
    $uploader = User::factory()->create();
    $brand = Brand::factory()->create();
    // Caduca el 2027-06-05 (creado hace 56 días): dentro del aviso.
    $soon = storedAsset(['brand_id' => $brand->id, 'uploaded_by' => $uploader->id, 'created_at' => '2027-04-06 00:00:00']);
    $soon2 = storedAsset(['brand_id' => $brand->id, 'uploaded_by' => $uploader->id, 'created_at' => '2027-04-07 00:00:00']);
    // Caduca en 20 días: todavía no.
    $later = storedAsset(['brand_id' => $brand->id, 'uploaded_by' => $uploader->id, 'created_at' => '2027-04-21 00:00:00']);

    expect(resolve(PruneMedia::class)->handle()['warned'])->toBe(2);
    Notification::assertSentToTimes($uploader, MediaExpiring::class, 1);
    Notification::assertSentTo($uploader, MediaExpiring::class, fn (MediaExpiring $n): bool => $n->count === 2 && $n->brand->is($brand) && $n->days === 7);
    expect($soon->refresh()->expiry_notified_at)->not->toBeNull()
        ->and($soon2->refresh()->expiry_notified_at)->not->toBeNull()
        ->and($later->refresh()->expiry_notified_at)->toBeNull();

    expect(resolve(PruneMedia::class)->handle()['warned'])->toBe(0);
    Notification::assertSentToTimes($uploader, MediaExpiring::class, 1);
});

it('sin autor avisa a la administración de la marca', function (): void {
    Notification::fake();
    $admin = User::factory()->create();
    $editor = User::factory()->create();
    $brand = Brand::factory()->withMember($admin, BrandRole::Admin)->withMember($editor, BrandRole::Editor)->create();
    storedAsset(['brand_id' => $brand->id, 'uploaded_by' => null, 'created_at' => '2027-04-06 00:00:00']);

    resolve(PruneMedia::class)->handle();

    Notification::assertSentTo($admin, MediaExpiring::class);
    Notification::assertNotSentTo($editor, MediaExpiring::class);
});

it('cada regla en 0 queda desactivada', function (): void {
    Notification::fake();
    config()->set('media.retention', ['published_days' => 0, 'unused_days' => 0, 'warn_days' => 7, 'orphan_hours' => 48]);
    $published = storedAsset();
    publishedPost($published, '2026-01-01 10:00:00');
    storedAsset(['created_at' => '2026-01-01 00:00:00']);

    expect(resolve(PruneMedia::class)->handle())->toBe(['pruned' => 0, 'expired' => 0, 'warned' => 0])
        ->and(MediaAsset::query()->count())->toBe(2);
    Notification::assertNothingSent();
});

it('el comando aplica la retención y la tarea está programada', function (): void {
    $old = storedAsset(['created_at' => '2027-01-01 00:00:00']);

    $this->artisan('media:prune')
        ->expectsOutput('0 originales borrados, 1 archivos caducados, 0 avisados, 0 huérfanos borrados.')
        ->assertSuccessful();

    expect(MediaAsset::query()->find($old->id))->toBeNull();
});

it('la cuota usa la de la marca o la general, y 0 es sin límite', function (): void {
    config()->set('media.quota_mb', 100);
    $brand = Brand::factory()->create();
    $own = Brand::factory()->create(['media_quota_mb' => 2]);

    expect($brand->mediaQuotaBytes())->toBe(100 * 1024 * 1024)
        ->and($own->mediaQuotaBytes())->toBe(2 * 1024 * 1024);

    config()->set('media.quota_mb', 0);
    expect($brand->mediaQuotaBytes())->toBeNull();
});

it('el espacio usado no cuenta los originales ya borrados ni otras marcas', function (): void {
    $brand = Brand::factory()->create();
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 1_000]);
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 500]);
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 9_000, 'original_pruned_at' => now()]);
    MediaAsset::factory()->create(['size_bytes' => 7_000]);

    expect($brand->mediaUsedBytes())->toBe(1_500);
});

it('rechaza la subida que no cabe en la cuota y borra lo subido', function (): void {
    Queue::fake();
    $brand = Brand::factory()->create(['media_quota_mb' => 1]);
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 1024 * 1024 - 10]);
    Storage::disk(MediaAsset::DISK)->put('brands/x/uploads/a.jpg', str_repeat('x', 20));

    expect(fn () => resolve(AddMediaToLibrary::class)->handle($brand, null, ['brands/x/uploads/a.jpg' => 'a.jpg']))
        ->toThrow(MediaQuotaExceeded::class, 'No hay espacio: la marca usa 1.0 MB de 1.0 MB.');

    Storage::disk(MediaAsset::DISK)->assertMissing('brands/x/uploads/a.jpg');
    expect(MediaAsset::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('acepta la subida que cabe justo', function (): void {
    Queue::fake();
    $brand = Brand::factory()->create(['media_quota_mb' => 1]);
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 1024 * 1024 - 20]);
    Storage::disk(MediaAsset::DISK)->put('brands/x/uploads/a.jpg', str_repeat('x', 20));

    expect(resolve(AddMediaToLibrary::class)->handle($brand, null, ['brands/x/uploads/a.jpg' => 'a.jpg']))->toHaveCount(1);
});

it('la biblioteca muestra el espacio usado y avisa si la subida no cabe', function (): void {
    Queue::fake();
    [, $brand] = editorMember();
    $brand->forceFill(['media_quota_mb' => 1])->save();
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 1024 * 1024]);

    livewire(ManageMediaAssets::class)
        ->assertSee('Espacio usado: 1.0 MB de 1.0 MB.')
        ->callAction('upload', data: ['files' => [UploadedFile::fake()->image('playa.jpg', 100, 100)]])
        ->assertNotified('No hay espacio: la marca usa 1.0 MB de 1.0 MB. Borra archivos que ya no necesites y vuelve a subir.');

    expect(MediaAsset::query()->count())->toBe(1);
});

it('sin límite muestra solo el espacio usado', function (): void {
    config()->set('media.quota_mb', 0);
    editorMember();

    livewire(ManageMediaAssets::class)->assertSee('Espacio usado: 0.0 B.');
});

it('respeta los límites exactos de cada plazo', function (): void {
    // Publicada hace 30 días justos: se poda. Un segundo después: todavía no.
    $exact = storedAsset();
    publishedPost($exact, '2027-05-02 03:00:00');
    $almost = storedAsset();
    publishedPost($almost, '2027-05-02 03:00:01');
    // Subido hace 60 días justos: aún no caduca (caduca lo anterior).
    $unused = storedAsset(['created_at' => '2027-04-02 03:00:00']);

    $result = resolve(PruneMedia::class)->handle();

    expect($result['pruned'])->toBe(1)
        ->and($exact->refresh()->isPruned())->toBeTrue()
        ->and($almost->refresh()->isPruned())->toBeFalse()
        ->and($result['expired'])->toBe(0)
        ->and(MediaAsset::query()->find($unused->id))->not->toBeNull();
});

it('avisa desde 7 días antes de caducar, no antes', function (): void {
    Notification::fake();
    // Caduca justo dentro de 7 días: se avisa. Un segundo más tarde: todavía no.
    $edge = storedAsset(['created_at' => '2027-04-09 03:00:00']);
    $outside = storedAsset(['created_at' => '2027-04-09 03:00:01']);

    expect(resolve(PruneMedia::class)->handle()['warned'])->toBe(0);

    $edge->forceFill(['created_at' => '2027-04-09 02:59:59'])->save();
    expect(resolve(PruneMedia::class)->handle()['warned'])->toBe(1)
        ->and($outside->refresh()->expiry_notified_at)->toBeNull();
});

it('con el aviso en 0 caduca igual pero no avisa', function (): void {
    Notification::fake();
    config()->set('media.retention.warn_days', 0);
    storedAsset(['created_at' => '2027-04-06 00:00:00']);
    $old = storedAsset(['created_at' => '2027-01-01 00:00:00']);

    expect(resolve(PruneMedia::class)->handle())->toBe(['pruned' => 0, 'expired' => 1, 'warned' => 0])
        ->and(MediaAsset::query()->find($old->id))->toBeNull();
    Notification::assertNothingSent();
});

it('usa la fecha que le pasan como "ahora"', function (): void {
    $asset = storedAsset(['created_at' => '2027-05-20 00:00:00']);

    expect(resolve(PruneMedia::class)->handle(CarbonImmutable::parse('2027-09-01 00:00:00', 'UTC'))['expired'])->toBe(1)
        ->and(MediaAsset::query()->find($asset->id))->toBeNull();
});

it('si quien subió ya no existe avisa a la administración', function (): void {
    Notification::fake();
    $admin = User::factory()->create();
    $gone = User::factory()->create();
    $brand = Brand::factory()->withMember($admin, BrandRole::Admin)->create();
    storedAsset(['brand_id' => $brand->id, 'uploaded_by' => $gone->id, 'created_at' => '2027-04-06 00:00:00']);
    $gone->delete();

    resolve(PruneMedia::class)->handle();

    Notification::assertSentTo($admin, MediaExpiring::class, fn (MediaExpiring $n): bool => $n->count === 1);
});

it('la subida que no cabe por un byte se rechaza', function (): void {
    $brand = Brand::factory()->create(['media_quota_mb' => 1]);
    MediaAsset::factory()->create(['brand_id' => $brand->id, 'size_bytes' => 1024 * 1024 - 19]);
    Storage::disk(MediaAsset::DISK)->put('brands/x/uploads/a.jpg', str_repeat('x', 20));

    expect(fn () => resolve(AddMediaToLibrary::class)->handle($brand, null, ['brands/x/uploads/a.jpg' => 'a.jpg']))
        ->toThrow(MediaQuotaExceeded::class);
});

it('con plazos de un día cada regla sigue activa', function (): void {
    Notification::fake();
    config()->set('media.retention', ['published_days' => 1, 'unused_days' => 1, 'warn_days' => 1, 'orphan_hours' => 48]);
    $published = storedAsset();
    publishedPost($published, '2027-05-30 00:00:00');
    $expired = storedAsset(['created_at' => '2027-05-30 00:00:00']);
    storedAsset(['created_at' => '2027-05-31 12:00:00']);

    expect(resolve(PruneMedia::class)->handle())->toBe(['pruned' => 1, 'expired' => 1, 'warned' => 1])
        ->and(MediaAsset::query()->find($expired->id))->toBeNull();
});

it('manda un correo por marca y por persona que subió', function (): void {
    Notification::fake();
    $uploader = User::factory()->create();
    $admin = User::factory()->create();
    $one = Brand::factory()->withMember($admin, BrandRole::Admin)->create();
    $two = Brand::factory()->create();
    storedAsset(['brand_id' => $one->id, 'uploaded_by' => $uploader->id, 'created_at' => '2027-04-06 00:00:00']);
    storedAsset(['brand_id' => $one->id, 'uploaded_by' => null, 'created_at' => '2027-04-06 00:00:00']);
    storedAsset(['brand_id' => $two->id, 'uploaded_by' => $uploader->id, 'created_at' => '2027-04-06 00:00:00']);

    resolve(PruneMedia::class)->handle();

    Notification::assertSentToTimes($uploader, MediaExpiring::class, 2);
    Notification::assertSentTo($uploader, MediaExpiring::class, fn (MediaExpiring $n): bool => $n->brand->is($two) && $n->count === 1);
    Notification::assertSentToTimes($admin, MediaExpiring::class, 1);
});
