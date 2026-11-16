<?php

namespace App\Console\Commands;

use App\Services\Sincronizacion\ProgramacionMensual;
use Illuminate\Console\Command;

class ProgramarSincronizacionMensual extends Command
{
    protected $signature = 'sincronizacion:mensual';

    protected $description = 'Comprueba la programación mensual guardada y encola el período pendiente.';

    public function handle(ProgramacionMensual $programacion): int
    {
        $resultado = $programacion->comprobar();
        $this->info($resultado && $resultado['nueva'] ? 'Sincronización mensual encolada.' : 'No corresponde iniciar una nueva ejecución mensual.');

        return self::SUCCESS;
    }
}
