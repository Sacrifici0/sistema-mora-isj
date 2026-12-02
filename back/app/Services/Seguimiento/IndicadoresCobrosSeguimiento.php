<?php

declare(strict_types=1);

namespace App\Services\Seguimiento;

use App\Models\ConsultaCobrosSeguimiento;
use App\Models\CorteMuestra;
use Illuminate\Support\Facades\DB;

class IndicadoresCobrosSeguimiento
{
    private const ESTADOS = [
        'pago_informado',
        'otra_anulacion',
        'indeterminado',
        'sin_cobros_informados',
        'sin_informacion_confiable',
    ];

    public function calcular(
        ConsultaCobrosSeguimiento $consulta
    ): ?array {
        if (
    !$consulta->completada()
    || $consulta->version_criterio_temporal
        !== ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL
) {
    return null;
}

        $desde = CorteMuestra::query()
            ->findOrFail($consulta->corte_desde_id);

        $hasta = CorteMuestra::query()
            ->findOrFail($consulta->corte_hasta_id);

        return $this->calcularParaCortes($desde, $hasta, $consulta->periodos_institucionales ?? [],
            $consulta->importacion_geo_id, $consulta->importacion_sucive_id);
    }

    public function calcularParaCortes(CorteMuestra $desde, CorteMuestra $hasta, array $periodos,
        ?int $importacionGeo = null, ?int $importacionSucive = null): array
    {
        $inicio = $desde->generado_en
            ->copy()
            ->utc()
            ->format('Y-m-d H:i:s');

        $fin = $hasta->generado_en
            ->copy()
            ->utc()
            ->format('Y-m-d H:i:s');

        $sql = <<<'SQL'
WITH parametros AS (
    SELECT
        CAST(? AS bigint) AS corte_id,
        CAST(? AS timestamp) AS inicio,
        CAST(? AS timestamp) AS fin,
        CAST(? AS bigint) AS importacion_geo,
        CAST(? AS bigint) AS importacion_sucive,
        CAST(? AS jsonb) AS periodos
),

periodos_institucionales AS (
    SELECT
        CAST(p.valor->>'fuente_id' AS bigint) AS fuente_id,

        p.valor->>'estado' AS estado,

        (
            CAST(p.valor->>'inicio' AS timestamptz)
            AT TIME ZONE 'UTC'
        ) AS inicio,

        (
            CAST(p.valor->>'fin' AS timestamptz)
            AT TIME ZONE 'UTC'
        ) AS fin

    FROM parametros par

    CROSS JOIN LATERAL
        jsonb_each(par.periodos) AS p(nombre, valor)
),

integrantes AS (
    SELECT
        cp.padron_id,
        p.cm,
        p.fuente_id
    FROM corte_padrones cp
    JOIN padrones p
        ON p.id = cp.padron_id
    CROSS JOIN parametros par
    WHERE cp.corte_id = par.corte_id
),

gestiones AS (
    SELECT
        d.padron_id,
        COUNT(*) AS cantidad,
        MIN(ac.fecha_hora) AS primera_gestion
    FROM acciones ac
    JOIN deudas d
        ON d.id = ac.deuda_id
    JOIN integrantes m
        ON m.padron_id = d.padron_id
    CROSS JOIN parametros par
    WHERE ac.fecha_hora > par.inicio
        AND ac.fecha_hora <= par.fin
    GROUP BY d.padron_id
),

importaciones AS (
    SELECT
        i.id,
        i.fuente_id,

        pi.inicio AS inicio_institucional,
        pi.fin AS fin_institucional,

        (
            i.estado = 'ok'
            AND NOT i.provisional
        ) AS confiable

    FROM importaciones_cobros i

    CROSS JOIN parametros par

    JOIN periodos_institucionales pi
        ON pi.fuente_id = i.fuente_id
        AND pi.estado = 'disponible'

    WHERE i.id IN (
        par.importacion_geo,
        par.importacion_sucive
    )
),

observaciones_validas AS (
    SELECT
        m.padron_id,
        i.id AS importacion_id,
        c.id AS cobro_id,

        CAST(
            LEFT(o.datos->>'FECHA_COBRO', 10)
            AS date
        ) AS fecha_cobro,

        CASE
            WHEN LENGTH(o.datos->>'FECHA_COBRO') > 10
            THEN CAST(
                SUBSTRING(
                    o.datos->>'FECHA_COBRO'
                    FROM 12 FOR 8
                ) AS time
            )
            ELSE NULL
        END AS hora_cobro,

        UPPER(
            TRIM(
                COALESCE(
                    o.datos->>'MOTIVO_ANULACION',
                    ''
                )
            )
        ) AS motivo,
        CAST(o.datos->>'IMPORTE_TOTAL' AS numeric) AS importe

    FROM observaciones_cobros o
    JOIN importaciones i
        ON i.id = o.importacion_id
    JOIN cobros_informados c
        ON c.id = o.cobro_informado_id
        AND c.fuente_id = i.fuente_id
    JOIN integrantes m
        ON m.cm = c.cm
        AND m.fuente_id = i.fuente_id
    WHERE o.resultado IN (
        'almacenado',
        'duplicado'
    )
),

cobros AS (
    SELECT
        padron_id,
        importacion_id,
        cobro_id,

        MIN(fecha_cobro) AS fecha_cobro,
        MIN(hora_cobro) AS hora_cobro,
        MIN(motivo) AS motivo,

        (
            COUNT(DISTINCT fecha_cobro) > 1

            OR COUNT(DISTINCT motivo) > 1

            OR COUNT(DISTINCT jsonb_build_array(importe)) > 1

            OR COUNT(
                DISTINCT COALESCE(
                    hora_cobro::text,
                    'SIN_HORA'
                )
            ) > 1
        ) AS contradictorio

    FROM observaciones_validas

    GROUP BY
        padron_id,
        importacion_id,
        cobro_id
),

limites_cobros AS (
    SELECT
        c.*,

        (
            (
                c.fecha_cobro
                + COALESCE(
                    c.hora_cobro,
                    TIME '00:00:00'
                )
            ) AT TIME ZONE 'America/Montevideo'
        ) AT TIME ZONE 'UTC' AS instante_minimo,

        (
            (
                c.fecha_cobro
                + COALESCE(
                    c.hora_cobro,
                    TIME '23:59:59'
                )
            ) AT TIME ZONE 'America/Montevideo'
        ) AT TIME ZONE 'UTC' AS instante_maximo

    FROM cobros c
),

clasificacion_temporal AS (
    SELECT
        c.*,

        CASE
            WHEN c.contradictorio
                THEN 'indeterminado'

            WHEN c.instante_maximo
                    <= i.inicio_institucional
                OR c.instante_minimo
                    > i.fin_institucional
                THEN 'fuera'

            WHEN c.instante_minimo
                    > i.inicio_institucional
                AND c.instante_maximo
                    <= i.fin_institucional
                THEN 'dentro'

            ELSE 'indeterminado'
        END AS estado_temporal

    FROM limites_cobros c

    JOIN importaciones i
        ON i.id = c.importacion_id
),

evidencias AS (
    SELECT
        c.padron_id,

        BOOL_OR(
            c.estado_temporal = 'dentro'
            AND c.motivo = 'PAGO'
        ) AS tiene_pago,

        BOOL_OR(
            c.estado_temporal = 'dentro'
            AND c.motivo NOT IN (
                'PAGO',
                '',
                'NO INFORMADO'
            )
        ) AS tiene_otra_anulacion,

        BOOL_OR(
            c.estado_temporal = 'indeterminado'
            OR (
                c.estado_temporal = 'dentro'
                AND c.motivo IN (
                    '',
                    'NO INFORMADO'
                )
            )
        ) AS tiene_indeterminado,

        BOOL_OR(
            c.estado_temporal = 'fuera'
        ) AS tiene_cobro_fuera,

        BOOL_OR(
            c.estado_temporal = 'dentro'
            AND c.motivo = 'PAGO'
            AND g.primera_gestion IS NOT NULL
            AND c.instante_minimo > g.primera_gestion
        ) AS pago_posterior_gestion,

        BOOL_OR(
            c.estado_temporal = 'dentro'
            AND c.motivo = 'PAGO'
            AND g.primera_gestion IS NOT NULL
            AND c.instante_maximo < g.primera_gestion
        ) AS pago_anterior_gestion,

        BOOL_OR(
            c.estado_temporal = 'dentro'
            AND c.motivo = 'PAGO'
            AND g.primera_gestion IS NOT NULL
            AND c.instante_minimo <= g.primera_gestion
            AND c.instante_maximo >= g.primera_gestion
        ) AS orden_gestion_indeterminado

    FROM clasificacion_temporal c
    LEFT JOIN gestiones g
        ON g.padron_id = c.padron_id
    GROUP BY c.padron_id
),

clasificacion_padrones AS (
    SELECT
        m.padron_id,

        (g.padron_id IS NOT NULL) AS gestionado,

        COALESCE(g.cantidad, 0) AS gestiones,

        CASE
            WHEN COALESCE(e.tiene_pago, false)
                THEN 'pago_informado'

            WHEN COALESCE(e.tiene_indeterminado, false)
                THEN 'indeterminado'

            WHEN COALESCE(e.tiene_cobro_fuera, false)
                THEN 'indeterminado'

            WHEN COALESCE(e.tiene_otra_anulacion, false)
                THEN 'otra_anulacion'

            WHEN NOT COALESCE(i.confiable, false)
                THEN 'sin_informacion_confiable'

            ELSE 'sin_cobros_informados'
        END AS estado,

        COALESCE(
            e.pago_posterior_gestion,
            false
        ) AS pago_posterior_gestion,

        COALESCE(
            e.pago_anterior_gestion,
            false
        ) AS pago_anterior_gestion,

        COALESCE(
            e.orden_gestion_indeterminado,
            false
        ) AS orden_gestion_indeterminado

    FROM integrantes m
    LEFT JOIN gestiones g
        ON g.padron_id = m.padron_id
    LEFT JOIN evidencias e
        ON e.padron_id = m.padron_id
    LEFT JOIN importaciones i
        ON i.fuente_id = m.fuente_id
)

SELECT
    gestionado,
    estado,
    COUNT(*) AS padrones,
    SUM(gestiones) AS gestiones,

    COUNT(*) FILTER (
        WHERE pago_posterior_gestion
    ) AS pagos_posteriores,

    COUNT(*) FILTER (
        WHERE NOT pago_posterior_gestion
            AND pago_anterior_gestion
            AND NOT orden_gestion_indeterminado
    ) AS pagos_anteriores,

    COUNT(*) FILTER (
        WHERE NOT pago_posterior_gestion
            AND orden_gestion_indeterminado
    ) AS orden_indeterminado

FROM clasificacion_padrones
GROUP BY gestionado, estado
SQL;

        $filas = DB::select($sql, [
    $desde->id,
    $inicio,
    $fin,
    $importacionGeo,
    $importacionSucive,

    json_encode(
        (object) $periodos,
        JSON_THROW_ON_ERROR
    ),
]);

        $gestionados = $this->grupoVacio();
        $noGestionados = $this->grupoVacio();

        foreach ($filas as $fila) {
            if ($fila->gestionado) {
                $this->acumular($gestionados, $fila);
            } else {
                $this->acumular($noGestionados, $fila);
            }
        }

        $totales = $this->grupoVacio();

        foreach ($totales as $campo => $valor) {
            $totales[$campo] =
                $gestionados[$campo]
                + $noGestionados[$campo];
        }

        return [
            'totales' => $this->conPorcentaje($totales),

            'gestionados' =>
                $this->conPorcentaje($gestionados),

            'no_gestionados' =>
                $this->conPorcentaje($noGestionados),
        ];
    }

    private function grupoVacio(): array
    {
        return [
            'padrones' => 0,
            'gestiones' => 0,
            ...array_fill_keys(self::ESTADOS, 0),
            'pagos_posteriores' => 0,
            'pagos_anteriores' => 0,
            'orden_indeterminado' => 0,
        ];
    }

    private function acumular(
        array &$grupo,
        object $fila
    ): void {
        $grupo['padrones'] += (int) $fila->padrones;

        $grupo['gestiones'] += (int) $fila->gestiones;

        $grupo[$fila->estado] += (int) $fila->padrones;

        $grupo['pagos_posteriores'] +=
            (int) $fila->pagos_posteriores;

        $grupo['pagos_anteriores'] +=
            (int) $fila->pagos_anteriores;

        $grupo['orden_indeterminado'] +=
            (int) $fila->orden_indeterminado;
    }

   private function conPorcentaje(array $grupo): array
{
    $evaluables =
        $grupo['pago_informado']
        + $grupo['otra_anulacion']
        + $grupo['sin_cobros_informados'];

    $grupo['padrones_evaluables'] = $evaluables;

    $grupo['padrones_no_evaluables'] =
        $grupo['padrones'] - $evaluables;

    $grupo['porcentaje_pago_informado'] =
        $evaluables > 0
            ? round(
                $grupo['pago_informado']
                / $evaluables * 100,
                2
            )
            : null;

    return $grupo;
}
}
