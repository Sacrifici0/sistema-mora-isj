<?php

declare(strict_types=1);

namespace App\Services\Auditoria;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Particiones mensuales de `auditorias` (GM-36). Crear una que ya existe no
 * hace nada, así la migración y el comando programado pueden llamarla igual.
 */
class ParticionesAuditoria
{
    /** @return list<string> nombres de las particiones creadas o ya existentes */
    public function asegurar(CarbonImmutable $desde, int $meses): array
    {
        $nombres = [];
        $inicio = $desde->startOfMonth();

        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $nombre = 'auditorias_'.$mes->format('Y_m');

            DB::statement(sprintf(
                "CREATE TABLE IF NOT EXISTS %s PARTITION OF auditorias FOR VALUES FROM ('%s') TO ('%s')",
                $nombre,
                $mes->format('Y-m-d'),
                $mes->addMonth()->format('Y-m-d'),
            ));
            $this->protegerContraTruncate($nombre);

            $nombres[] = $nombre;
        }

        return $nombres;
    }

    /**
     * Los triggers de fila del padre se clonan a cada partición, pero los de
     * TRUNCATE no: sin esto, truncar una partición directamente la vaciaría.
     */
    public function protegerContraTruncate(string $tabla): void
    {
        DB::statement(sprintf(
            'CREATE OR REPLACE TRIGGER auditorias_sin_truncate BEFORE TRUNCATE ON %s '.
            'FOR EACH STATEMENT EXECUTE FUNCTION auditorias_inmutable()',
            $tabla,
        ));
    }
}
