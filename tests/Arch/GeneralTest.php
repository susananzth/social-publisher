<?php

declare(strict_types=1);

arch()->preset()->php();
arch()->preset()->security();

arch('código estricto')
    ->expect('App')
    ->toUseStrictTypes();

arch('sin funciones de depuración olvidadas')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('la app no lee env() fuera de config/')
    ->expect('env')
    ->not->toBeUsed();

arch('los enums son enums puros de valor')
    ->expect('App\Enums')
    ->toBeStringBackedEnums();

arch('los modelos no dependen de HTTP, acciones, Filament ni conectores')
    ->expect('App\Models')
    ->not->toUse(['App\Http', 'App\Actions', 'App\Filament', 'App\Services', 'App\Policies']);

arch('las acciones no dependen de HTTP ni de Filament')
    ->expect('App\Actions')
    ->not->toUse([Illuminate\Http\Request::class, 'App\Http', 'App\Filament', 'Filament', 'Livewire'])
    ->and('App\Actions')->toBeFinal();

arch('los conectores no conocen la interfaz ni las acciones')
    ->expect('App\Services\Publishing')
    ->not->toUse(['App\Http', 'App\Filament', 'App\Actions', 'App\Policies', 'Filament', 'Livewire']);

arch('los servicios de medios no conocen la interfaz ni las acciones')
    ->expect('App\Services\Media')
    ->not->toUse(['App\Http', 'App\Filament', 'App\Actions', 'App\Policies', 'Filament', 'Livewire'])
    ->toBeFinal();

arch('cada conector implementa Publisher')
    ->expect('App\Services\Publishing\Connectors')
    ->toImplement(App\Services\Publishing\Publisher::class)
    ->toBeFinal();

arch('las excepciones del dominio son finales')
    ->expect('App\Exceptions')
    ->toBeFinal()
    ->toExtend(Exception::class);

arch('las políticas no escriben: solo deciden')
    ->expect('App\Policies')
    ->toBeFinal()
    ->not->toUse(['App\Actions', Illuminate\Support\Facades\DB::class]);
