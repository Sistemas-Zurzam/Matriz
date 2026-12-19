<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Copia de seguridad diaria (de madrugada, fuera del horario de uso).
Schedule::command('respaldo:crear')->dailyAt('02:30')->onOneServer()->withoutOverlapping();

// Verificación diaria de la cadena de la bitácora; si está rota queda un registro crítico en el log.
Schedule::command('bitacora:verificar')->dailyAt('03:00')->onOneServer();
