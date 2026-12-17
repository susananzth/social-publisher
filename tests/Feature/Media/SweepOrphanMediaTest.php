<?php

declare(strict_types=1);

use App\Actions\Media\SweepOrphanMedia;
use App\Models\Brand;
use App\Models\MediaAsset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake(MediaAsset::DISK);
    config()->set('media.retention.orphan_hours', 48);
});

/** Guarda un archivo en el bucket falso con la fecha de modificación dada. */
function putAt(string $path, string $modifiedAt): void
{
    Storage::disk(MediaAsset::DISK)->put($path, 'x');
    touch(Storage::disk(MediaAsset::DISK)->path($path), CarbonImmutable::parse($modifiedAt, 'UTC')->getTimestamp());
}

it('borra los archivos viejos que ningún registro usa y deja el resto', function (): void {
    $brand = Brand::factory()->create();
    $dir = MediaAsset::directoryFor($brand);
    $asset = MediaAsset::factory()->create(['brand_id' => $brand->id, 'path' => "{$dir}/media/a.mp4", 'thumbnail_path' => "{$dir}/media/a.jpg"]);
    putAt($asset->path, '2027-01-01');
    putAt((string) $asset->thumbnail_path, '2027-01-01');
    putAt("{$dir}/uploads/huerfano.jpg", '2027-01-01');
    putAt("{$dir}/uploads/reciente.jpg", '2027-06-01 10:00:00');

    $count = resolve(SweepOrphanMedia::class)->handle(CarbonImmutable::parse('2027-06-02 12:00:00', 'UTC'));

    expect($count)->toBe(1);
    Storage::disk(MediaAsset::DISK)->assertMissing("{$dir}/uploads/huerfano.jpg");
    Storage::disk(MediaAsset::DISK)->assertExists([$asset->path, (string) $asset->thumbnail_path, "{$dir}/uploads/reciente.jpg"]);
});

it('respeta el plazo exacto de gracia', function (): void {
    $dir = MediaAsset::directoryFor(Brand::factory()->create());
    putAt("{$dir}/uploads/justo.jpg", '2027-06-01 00:00:00');
    putAt("{$dir}/uploads/antes.jpg", '2027-05-31 23:59:59');

    expect(resolve(SweepOrphanMedia::class)->handle(CarbonImmutable::parse('2027-06-03 00:00:00', 'UTC')))->toBe(1);
    Storage::disk(MediaAsset::DISK)->assertExists("{$dir}/uploads/justo.jpg");
});

it('un archivo de otra marca no protege a uno con la misma ruta en esta', function (): void {
    $mine = Brand::factory()->create();
    $other = Brand::factory()->create();
    $path = MediaAsset::directoryFor($mine).'/uploads/a.jpg';
    MediaAsset::factory()->create(['brand_id' => $other->id, 'path' => $path]);
    putAt($path, '2027-01-01');

    expect(resolve(SweepOrphanMedia::class)->handle(CarbonImmutable::parse('2027-06-02', 'UTC')))->toBe(1);
});

it('no toca carpetas que no son de una marca ni fuera de brands/', function (): void {
    // "0x" va antes que "1" al ordenar: se salta y se sigue con las demás.
    putAt('brands/0x/logo.png', '2027-01-01');
    putAt('brands/plantillas/logo.png', '2027-01-01');
    putAt('brands/1/uploads/huerfano.jpg', '2027-01-01');
    putAt('livewire-tmp/abc.jpg', '2027-01-01');
    putAt('otros/archivo.txt', '2027-01-01');

    expect(resolve(SweepOrphanMedia::class)->handle(CarbonImmutable::parse('2027-06-02', 'UTC')))->toBe(1);
    Storage::disk(MediaAsset::DISK)->assertExists(['brands/0x/logo.png', 'brands/plantillas/logo.png', 'livewire-tmp/abc.jpg', 'otros/archivo.txt']);
});

it('con 0 horas no borra nada', function (): void {
    config()->set('media.retention.orphan_hours', 0);
    putAt('brands/1/uploads/a.jpg', '2020-01-01');

    expect(resolve(SweepOrphanMedia::class)->handle())->toBe(0);
    Storage::disk(MediaAsset::DISK)->assertExists('brands/1/uploads/a.jpg');
});

it('con 1 hora ya borra', function (): void {
    config()->set('media.retention.orphan_hours', 1);
    putAt('brands/1/uploads/a.jpg', '2027-06-01 10:00:00');

    expect(resolve(SweepOrphanMedia::class)->handle(CarbonImmutable::parse('2027-06-01 12:00:00', 'UTC')))->toBe(1);
});

it('usa la hora actual si no le pasan una', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-02 00:00:00', 'UTC'));
    putAt('brands/1/uploads/a.jpg', '2027-01-01');

    expect(resolve(SweepOrphanMedia::class)->handle())->toBe(1);
});
