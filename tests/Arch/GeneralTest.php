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
