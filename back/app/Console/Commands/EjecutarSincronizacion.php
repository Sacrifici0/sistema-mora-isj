<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\EjecutarSincronizacion as EjecutarSincronizacionJob;
use App\Models\Sincronizacion;
use App\Services\Sincronizacion\EjecutorSincronizacion;
use App\Services\Sincronizacion\ProgramacionMensual;
use App\Services\Sincronizacion\SincronizacionEnCurso;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class EjecutarSincronizacion extends Command
{
    protected $signature = 'sincronizacion:ejecutar {--ahora : Ejecuta en este proceso en lugar de encolar}';

    protected $description = 'Ejecuta la sincronización completa con la API institucional.';

    public function handle(EjecutorSincronizacion $ejecutor): int
    {
        if (app(ProgramacionMensual::class)->reemplazaDiaria()) {
            $this->info('La programación mensual reemplaza la ejecución automática diaria.');

            return self::SUCCESS;
        }
        if ($ejecutor->importadores() === []) {
            $this->warn('No hay importadores configurados todavía.');

            return self::SUCCESS;
        }

        $ejecucionId = (string) Str::uuid();

        if (! $this->option('ahora')) {
            EjecutarSincronizacionJob::dispatch($ejecucionId, Sincronizacion::AUTOMATICO);
            $this->info("Sincronización encolada ({$ejecucionId}).");

            return self::SUCCESS;
        }

        try {
            $ejecutor->ejecutar($ejecucionId, Sincronizacion::AUTOMATICO, null);
        } catch (SincronizacionEnCurso $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        Sincronizacion::where('ejecucion_id', $ejecucionId)->orderBy('id')->get()
            ->each(fn (Sincronizacion $s) => $this->line(sprintf(
                '%s: %s, %d registros, %d creados, %d actualizados, %d sin cambios, %d errores, %.1f s',
                $s->endpoint, $s->estado, $s->cantidad_registros, $s->cantidad_creados,
                $s->cantidad_actualizados, $s->cantidad_sin_cambios, $s->cantidad_errores,
                $s->fecha_inicio->diffInMilliseconds($s->fecha_fin) / 1000,
            )));

        return self::SUCCESS;
    }
}
