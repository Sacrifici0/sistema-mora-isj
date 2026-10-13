<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Integrations\Institucional\ClienteInstitucional;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

class ProbarApiInstitucional extends Command
{
    protected $signature = 'institucional:probar';

    protected $description = 'Prueba la conexion con la API institucional (GeoPagos) y muestra el resultado.';

    public function handle(ClienteInstitucional $cliente): int
    {
        try {
            $resultado = $cliente->probar();
            $this->info("Conexion correcta con {$resultado['endpoint']}: {$resultado['registros']} registros en la ventana de un dia.");

            return self::SUCCESS;
        } catch (RequestException $e) {
            $this->error('La API institucional respondio HTTP '.$e->response->status().'.');

            return self::FAILURE;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
