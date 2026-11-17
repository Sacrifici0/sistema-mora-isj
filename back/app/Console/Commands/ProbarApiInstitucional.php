<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\ErrorInstitucional;
use Illuminate\Console\Command;
use Throwable;

class ProbarApiInstitucional extends Command
{
    protected $signature = 'institucional:probar';

    protected $description = 'Prueba la conexión con la API institucional (Geo Tributo) y muestra el resultado.';

    public function handle(ClienteInstitucional $cliente): int
    {
        try {
            $resultado = $cliente->probar();
            $this->info("Conexión correcta con {$resultado['endpoint']}: {$resultado['registros']} registros en la ventana de un día.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $error = ErrorInstitucional::describir($e);
            $this->error($error['mensaje'].' ('.$error['detalle'].')');

            return self::FAILURE;
        }
    }
}
