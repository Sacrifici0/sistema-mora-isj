<?php

namespace App\Console\Commands;

use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ProgramarSincronizacionMensual extends Command
{
    protected $signature = 'sincronizacion:mensual';

    protected $description = 'Encola una única sincronización de pendientes del mes actual desde el día 1 a las 02:00 de Uruguay.';

    public function handle(EjecucionesSincronizacion $ejecuciones): int
    {
        if (! config('sincronizacion.mensual')) {
            $this->info('La sincronización mensual está desactivada.');

            return self::SUCCESS;
        }
        $ahora = CarbonImmutable::now('America/Montevideo');
        $programada = $ahora->startOfMonth()->setTime(2, 0);
        if ($ahora->lessThan($programada)) {
            return self::SUCCESS;
        }
        $resultado = $ejecuciones->iniciar(null, periodo: $ahora->format('Y-m'), programadaPara: $programada);
        $this->info($resultado['nueva'] ? 'Sincronización mensual encolada.' : 'El período ya fue registrado o hay otra sincronización en curso.');

        return self::SUCCESS;
    }
}
