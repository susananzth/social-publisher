<?php

declare(strict_types=1);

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
