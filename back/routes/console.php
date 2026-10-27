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

Artisan::command('sincronizacion:recuperar', function () {
    $cantidad = app(\App\Services\Sincronizacion\EjecucionesSincronizacion::class)->recuperarInterrumpidas();
    $cantidad += app(\App\Services\Sincronizacion\EjecucionesCobros::class)->recuperarInterrumpidas();
    $this->info("Ejecuciones interrumpidas recuperadas: {$cantidad}.");
})->purpose('Cierra importaciones interrumpidas para permitir una nueva ejecución.');

Schedule::command('sincronizacion:recuperar')->everyMinute()->withoutOverlapping();
