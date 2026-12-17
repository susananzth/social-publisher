<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Commands\DispatchQueueCheckJobsCommand;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;

// Salud: el latido prueba que el programador corre; el trabajo de prueba, que la cola procesa.
Schedule::command(ScheduleCheckHeartbeatCommand::class)->everyMinute();
Schedule::command(DispatchQueueCheckJobsCommand::class)->everyMinute();
Schedule::command(RunHealthChecksCommand::class)->everyMinute();

// Métricas de Horizon (gráficas de rendimiento).
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Cola de publicación: manda las vencidas y rescata las que quedaron a medias.
Schedule::command('posts:dispatch-due')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('posts:recover-stuck')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Retención de medios (config/media.php): una vez al día, de madrugada.
Schedule::command('media:prune')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
