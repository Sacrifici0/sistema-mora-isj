<?php

namespace App\Jobs;

use App\Integrations\Institucional\ImportadorCobros;
use App\Services\Sincronizacion\ConsultasRevision;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConsultarCobrosRevision implements ShouldQueue
{
    use Queueable;

    // Las liberaciones por concurrencia no consumen intentos HTTP: se cuentan en la solicitud.
    public int $tries = 0;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public int $consultaId) {}

    public function handle(ConsultasRevision $consultas, ImportadorCobros $importador): void
    {
        if (! DB::selectOne('SELECT pg_try_advisory_lock(271026, 6) AS adquirido')->adquirido) {
            $this->release(30);

            return;
        }
        try {
            $consultas->procesar($this->consultaId, $importador);
        } catch (Throwable $e) {
            $consultas->fallar($this->consultaId, 'No se pudo completar la consulta de cobros.', false);
            // Si falló la base de datos, dejar que la cola registre el fallo.
            if ($e instanceof QueryException) {
                throw $e;
            }
        } finally {
            DB::select('SELECT pg_advisory_unlock(271026, 6)');
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(ConsultasRevision::class)->fallar($this->consultaId, 'El trabajador interrumpió la consulta de cobros.', true);
    }
}
