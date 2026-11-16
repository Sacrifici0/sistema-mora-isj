<?php

namespace App\Jobs;

use App\Integrations\Institucional\ImportacionCancelada;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Models\User;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SincronizarPendientes implements ShouldQueue
{
    use Queueable;

    public int $timeout = 21600;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public int $ejecucionId) {}

    public function handle(ImportadorPendientes $importador, EjecucionesSincronizacion $ejecuciones): void
    {
        if (! $ejecuciones->comenzar($this->ejecucionId)) {
            return;
        }
        $user = User::find(DB::table('ejecuciones_sincronizacion')->where('id', $this->ejecucionId)->value('user_id'));
        $mensual = DB::table('ejecuciones_sincronizacion')->where('id', $this->ejecucionId)->value('disparo') === 'mensual';
        if (! $mensual && (! $user || ! EjecucionesSincronizacion::puedeVer($user) || ! $user->tienePermiso('sincronizar'))) {
            $ejecuciones->finalizar($this->ejecucionId, 'La cuenta solicitante ya no tiene autorización para sincronizar.');

            return;
        }
        $limite = DB::table('ejecuciones_sincronizacion')->where('id', $this->ejecucionId)->value('limite_por_origen');
        if ($limite !== null && ! app()->environment('local')) {
            $ejecuciones->finalizar($this->ejecucionId, 'La carga limitada de pendientes está disponible solo en desarrollo local.');

            return;
        }
        $origenes = array_keys($ejecuciones->obtener($this->ejecucionId)['origenes']);
        foreach ($origenes as $origen) {
            try {
                $ejecuciones->comprobarActiva($this->ejecucionId);
            } catch (ImportacionCancelada) {
                break;
            }
            $resultado = $importador->importarOrigen($origen,
                function (string $fase, int $recibidas, ?array $resumen = null, ?int $total = null) use ($ejecuciones, $origen) {
                    $ejecuciones->comprobarActiva($this->ejecucionId);
                    $ejecuciones->avance($this->ejecucionId, $origen, ['estado' => $fase, 'recibidas' => $recibidas, 'resumen' => $resumen, 'total' => $total]);
                },
                $this->ejecucionId, $limite);
            $ejecuciones->avance($this->ejecucionId, $origen, $resultado);
        }
        $ejecuciones->finalizar($this->ejecucionId);
    }

    public function failed(?Throwable $exception): void
    {
        app(EjecucionesSincronizacion::class)->finalizar($this->ejecucionId,
            'El trabajador no pudo completar la ejecución. Podés iniciar una nueva importación.');
    }
}
