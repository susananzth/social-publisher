<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Network;
use App\Models\User;
use App\Services\Publishing\Connectors\FakePublisher;
use App\Services\Publishing\PublisherRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Conector falso para todas las redes hasta tener los reales (paso 1.8).
        // scoped: con Octane se crea de nuevo en cada petición.
        $this->app->scoped(PublisherRegistry::class, static fn (): PublisherRegistry => new PublisherRegistry(
            array_map(static fn (Network $network): FakePublisher => new FakePublisher($network), Network::cases()),
        ));
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        // Errores tempranos en desarrollo: carga perezosa, atributos inexistentes, asignación masiva.
        Model::shouldBeStrict(! $production);
        DB::prohibitDestructiveCommands($production);
        Date::use(CarbonImmutable::class);

        // Pulse: solo administradores de la plataforma.
        Gate::define('viewPulse', static fn (User $user): bool => $user->isPlatformAdmin());

        $this->registerHealthChecks($production);
    }

    private function registerHealthChecks(bool $production): void
    {
        $checks = [
            DatabaseCheck::new(),
            RedisCheck::new()->name('RedisQueue')->connectionName('default'),
            RedisCheck::new()->name('RedisCache')->connectionName('cache'),
            CacheCheck::new(),
            QueueCheck::new(),
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(3),
            HorizonCheck::new(),
            UsedDiskSpaceCheck::new()->warnWhenUsedSpaceIsAbovePercentage(80)->failWhenUsedSpaceIsAbovePercentage(90),
        ];

        if ($production) {
            $checks[] = DebugModeCheck::new();
        }

        Health::checks($checks);
    }
}
