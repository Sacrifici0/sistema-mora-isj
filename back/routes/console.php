<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// GM-36: se crean con meses de anticipación. Si el scheduler se detiene, los
// registros caen en auditorias_default y no se pierden.
Schedule::command('auditoria:particiones')->monthly();

// GM-44: sincronización diaria (INT-03). Hora y activación en config/sincronizacion.php.
Schedule::command('sincronizacion:ejecutar')
    ->dailyAt(config('sincronizacion.hora'))
    ->timezone(config('sincronizacion.zona_horaria'))
    ->when(fn () => config('sincronizacion.automatica'))
    ->withoutOverlapping();
