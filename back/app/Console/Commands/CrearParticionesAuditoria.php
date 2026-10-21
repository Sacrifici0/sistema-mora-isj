<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Auditoria\ParticionesAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CrearParticionesAuditoria extends Command
{
    protected $signature = 'auditoria:particiones {--meses=3 : Cantidad de meses a asegurar desde el actual}';

    protected $description = 'Crea las particiones mensuales de la auditoría que todavía no existen.';

    public function handle(ParticionesAuditoria $particiones): int
    {
        $meses = max(1, (int) $this->option('meses'));

        foreach ($particiones->asegurar(CarbonImmutable::now(), $meses) as $nombre) {
            $this->line($nombre);
        }

        return self::SUCCESS;
    }
}
