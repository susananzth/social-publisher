<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Spatie\Health\Http\Controllers\SimpleHealthCheckController;

// Salud para el monitor externo (UptimeRobot): 200 si todo está bien, 503 si algo falla. Sin detalles.
// El detalle de cada chequeo se ve dentro del panel.
Route::get('/health', SimpleHealthCheckController::class)->name('health');
