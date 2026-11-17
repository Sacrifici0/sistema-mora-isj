<?php

use App\Services\Sincronizacion\EjecucionesCobros;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use App\Services\Sincronizacion\ProgramacionMensual;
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
    $cantidad = app(EjecucionesSincronizacion::class)->recuperarInterrumpidas();
    $cantidad += app(EjecucionesCobros::class)->recuperarInterrumpidas();
    $this->info("Ejecuciones interrumpidas recuperadas: {$cantidad}.");
})->purpose('Cierra importaciones interrumpidas para permitir una nueva ejecución.');

Schedule::command('sincronizacion:recuperar')->everyMinute()->withoutOverlapping();
Schedule::command('revisiones:encolar-cobros')->everyMinute()->withoutOverlapping();
Schedule::command('sincronizacion:mensual')->everyMinute()->withoutOverlapping(5);

// GM-44: sincronización diaria (INT-03). Hora y activación en config/sincronizacion.php.
Schedule::command('sincronizacion:ejecutar')
    ->dailyAt(config('sincronizacion.hora'))
    ->timezone(config('sincronizacion.zona_horaria'))
    ->when(fn () => config('sincronizacion.automatica') && ! app(ProgramacionMensual::class)->reemplazaDiaria())
    ->withoutOverlapping();

// Cierre de las muestras (mensual o cuatrimestral, según cada una). No usa lastDayOfMonth(): calcula el día con la
// zona de la aplicación (UTC) y a esta hora en Montevideo allí ya es el mes siguiente.
Schedule::command('cortes:generar')
    ->dailyAt('23:30')
    ->timezone(config('sincronizacion.zona_horaria'))
    ->when(fn () => now(config('sincronizacion.zona_horaria'))->isLastOfMonth())
    ->withoutOverlapping();
