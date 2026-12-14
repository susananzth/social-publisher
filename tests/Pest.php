<?php

declare(strict_types=1);

use App\Enums\BrandRole;
use App\Models\Brand;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature');

/** ffmpeg y ffprobe están en la imagen de Docker; en el CI (setup-php) no. */
function ffmpegAvailable(): bool
{
    try {
        return Illuminate\Support\Facades\Process::run(['ffprobe', '-version'])->successful();
    } catch (Throwable) {
        return false;
    }
}

/**
 * Crea un archivo de muestra con ffmpeg y devuelve su ruta.
 *
 * @param  list<string>  $arguments
 */
function makeSample(string $dir, string $name, array $arguments): string
{
    Illuminate\Support\Facades\Process::run(['ffmpeg', '-v', 'error', '-y', ...$arguments, $dir.'/'.$name])->throw();

    return $dir.'/'.$name;
}

/**
 * Un usuario con ese rol en una marca nueva, ya dentro del panel y de esa marca.
 *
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
