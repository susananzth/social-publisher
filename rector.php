<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use RectorLaravel\Set\LaravelSetList;

// En CI corre en modo revisión (--dry-run): sugiere, no modifica.
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withCache(__DIR__.'/storage/framework/cache/rector')
    ->withPhpSets()
    ->withComposerBased(laravel: true)
    ->withSets([
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
    )
    // Filament llama estos métodos desde su clase base: no pueden ser privados.
    ->withSkip([
        PrivatizeFinalClassMethodRector::class => [
            __DIR__.'/app/Filament/Resources/Posts/Pages/CreatePost.php',
            __DIR__.'/app/Filament/Resources/Posts/Pages/EditPost.php',
        ],
    ]);
