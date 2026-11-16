<?php

namespace App\Jobs;

use App\Integrations\Institucional\ImportadorCobros;
use App\Models\User;
use App\Services\Sincronizacion\EjecucionesCobros;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SincronizarDiaCobros implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public int $ejecucionId, public int $indice) {}

    public function handle(ImportadorCobros $importador, EjecucionesCobros $ejecuciones): void
    {
        $tarea = $ejecuciones->comenzar($this->ejecucionId, $this->indice);
        if (! $tarea) {
            return;
        }
        $usuario = User::find($tarea['user_id']);
        if (! $usuario || ! EjecucionesSincronizacion::puedeVer($usuario) || ! $usuario->tienePermiso('sincronizar')) {
            $ejecuciones->interrumpir($this->ejecucionId, 'La cuenta solicitante ya no tiene autorización para importar cobros.');

            return;
        }
        $resultado = $importador->importar($tarea['desde'], $tarea['hasta'], $tarea['origen'], 1000, $usuario->id, $this->ejecucionId,
            fn (int $importacion, array $resumen) => $ejecuciones->avance($this->ejecucionId, $this->indice, $importacion, $resumen),
            fn () => $ejecuciones->verificar($this->ejecucionId, $this->indice), $tarea['filtros'] ?? [])[0];
        $resultado['importacion_id'] = $resultado['id'];
        unset($resultado['id']);
        $ejecuciones->terminarTarea($this->ejecucionId, $this->indice, $resultado);
    }

    public function failed(?Throwable $exception): void
    {
        app(EjecucionesCobros::class)->interrumpir($this->ejecucionId,
            'El trabajador no pudo completar la ejecución. Podés reintentar los períodos pendientes.');
    }
}
