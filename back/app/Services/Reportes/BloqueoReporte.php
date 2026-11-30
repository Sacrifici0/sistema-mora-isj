<?php

namespace App\Services\Reportes;

use Illuminate\Support\Facades\DB;

class BloqueoReporte
{
    public function adquirir(int $reporteId): bool
    {
        $resultado = DB::selectOne(
            "SELECT pg_try_advisory_lock(
                hashtextextended(CAST(? AS text), 0)
            ) AS adquirido",
            ["reportes:{$reporteId}"],
            false
        );

        return (bool) $resultado->adquirido;
    }

    public function liberar(int $reporteId): void
    {
        DB::selectOne(
            "SELECT pg_advisory_unlock(
                hashtextextended(CAST(? AS text), 0)
            )",
            ["reportes:{$reporteId}"],
            false
        );
    }
}