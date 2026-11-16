<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Sincronizacion;
use App\Services\Sincronizacion\EjecutorSincronizacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EjecutarSincronizacion implements ShouldQueue
{
    use Queueable;

    /** Una corrida no se repite sola: la próxima es la programada o una manual. */
    public int $tries = 1;

    public int $timeout = 3 * 60 * 60;

    public function __construct(
        public readonly string $ejecucionId,
        public readonly string $disparo,
        public readonly ?int $userId = null,
    ) {}

    public function handle(EjecutorSincronizacion $ejecutor): void
    {
        if ($this->disparo === Sincronizacion::AUTOMATICO && config('sincronizacion.mensual')) {
            return;
        }
        $ejecutor->ejecutar($this->ejecucionId, $this->disparo, $this->userId);
    }
}
