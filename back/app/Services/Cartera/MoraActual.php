<?php

namespace App\Services\Cartera;

use Illuminate\Database\Eloquent\Builder;

/** Proyección de lectura: nunca persiste los días ni el rango calculados. */
class MoraActual
{
    public function diasSql(?string $fecha = null): string
    {
        $fecha ??= now('America/Montevideo')->toDateString();

        return "CASE WHEN deudas.fecha_primera_vencida <= DATE '$fecha' THEN DATE '$fecha' - deudas.fecha_primera_vencida END";
    }

    public function rangoSql(): string
    {
        $fecha = now('America/Montevideo')->toDateString();
        $dias = $this->diasSql($fecha);

        return "(SELECT r.id FROM rangos_mora r
            WHERE r.activo = true
              AND (r.tributo_id IS NULL OR r.tributo_id = deudas.tributo_id)
              AND (r.fecha_desde IS NULL OR r.fecha_desde <= DATE '$fecha')
              AND (r.fecha_hasta IS NULL OR r.fecha_hasta >= DATE '$fecha')
              AND ($dias) >= r.dia_desde
              AND (r.dia_hasta IS NULL OR ($dias) <= r.dia_hasta)
            ORDER BY (r.tributo_id IS NOT NULL) DESC, r.version DESC, r.id DESC LIMIT 1)";
    }

    public function proyectar(Builder $query): Builder
    {
        return $query->select('deudas.*')
            ->selectRaw($this->diasSql().' AS dias_mora')
            ->selectRaw($this->rangoSql().' AS rango_mora_id');
    }
}
