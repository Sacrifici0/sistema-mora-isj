<?php

namespace App\Console\Commands;

use App\Services\Reportes\RecuperarReportes;
use Illuminate\Console\Command;

class RecuperarReportesInterrumpidos extends Command
{
    protected $signature = 'reportes:recuperar';

    protected $description =
        'Recupera reportes cuya generación fue interrumpida.';

    public function handle(
        RecuperarReportes $servicio
    ): int {
        $cantidad = $servicio->recuperar();

        $this->info(
            "Reportes interrumpidos recuperados: {$cantidad}."
        );

        return self::SUCCESS;
    }
}