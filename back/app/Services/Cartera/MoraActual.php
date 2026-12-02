<?php

namespace App\Services\Cartera;

use App\Models\Deuda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonInterface;

/** Proyección de lectura: no escribe segmentos, días ni transiciones históricas. */
class MoraActual
{
    public function diasSql(?CarbonInterface $fechaReferencia = null): string
    {
        $fecha = ($fechaReferencia ?? now('America/Montevideo'))
            ->toDateString();

        return "CASE WHEN deudas.fecha_primera_vencida <= DATE '$fecha'
            THEN DATE '$fecha' - deudas.fecha_primera_vencida END";
    }

    /** Una fila por clase; si no hay coincidencias, una evaluación general sin clase. */
    public function evaluacionesSql(
    ?CarbonInterface $fechaReferencia = null
    ): string
    {
        $clases = ClasificacionDeudor::clasesSql();
        $dias = $this->diasSql($fechaReferencia);

        return "SELECT c.id AS clase_id, COALESCE(c.codigo, 'id:' || c.id::text) AS codigo, c.nombre,
                c.pad_tipo, c.modo_codigos, c.codigos AS codigos_regla, c.codigos_coincidentes,
                c.version AS version_regla, cfg.id AS configuracion_id, cfg.version AS version_configuracion,
                CASE WHEN cfg.clase_deudor_id IS NULL THEN 'general' ELSE 'especifica' END AS origen_configuracion,
                cfg.temprana_hasta, cfg.inicial_hasta,
                CASE WHEN ($dias) IS NULL OR cfg.id IS NULL THEN NULL
                     WHEN ($dias) <= cfg.temprana_hasta THEN 1
                     WHEN ($dias) <= cfg.inicial_hasta THEN 2 ELSE 3 END AS nivel
            FROM (SELECT 1) base
            LEFT JOIN LATERAL ($clases) c ON true
            LEFT JOIN LATERAL (
                SELECT perfil.* FROM configuraciones_mora perfil
                WHERE perfil.clase_deudor_id = c.id OR perfil.clase_deudor_id IS NULL
                ORDER BY (perfil.clase_deudor_id IS NOT NULL) DESC LIMIT 1
            ) cfg ON true";
    }

    /** Puente con las referencias existentes de acciones; no determina los límites. */
   public function idRangoSql(
        string $nivel,
        ?CarbonInterface $fechaReferencia = null
    ): string
    {
        $fecha = ($fechaReferencia ?? now('America/Montevideo'))
            ->toDateString();

        return "(SELECT r.id FROM rangos_mora r
            WHERE r.nivel = ($nivel)
            AND r.activo = true
            AND r.tributo_id IS NULL
            AND (r.fecha_desde IS NULL OR r.fecha_desde <= DATE '$fecha')
            AND (r.fecha_hasta IS NULL OR r.fecha_hasta >= DATE '$fecha')
            ORDER BY r.version DESC, r.id DESC LIMIT 1)";
    }

    public function proyectar(
    Builder $query,
    ?CarbonInterface $fechaReferencia = null
): Builder
{
    $fechaReferencia ??= now('America/Montevideo');

    $evaluaciones = $this->evaluacionesSql($fechaReferencia);

    $agregado = "SELECT
        jsonb_agg(to_jsonb(e) ORDER BY e.clase_id) AS evaluaciones,
        CASE
            WHEN COUNT(DISTINCT e.nivel) = 1
            AND COUNT(*) = COUNT(e.nivel)
            THEN MIN(e.nivel)
        END AS nivel_unico
        FROM ($evaluaciones) e";

    return $query
        ->join(
            DB::raw("LATERAL ($agregado) AS mora_actual"),
            DB::raw('true'),
            '=',
            DB::raw('true')
        )
        ->select('deudas.*')
        ->selectRaw(
            $this->diasSql($fechaReferencia).' AS dias_mora'
        )
        ->selectRaw(
            'mora_actual.evaluaciones AS evaluaciones_mora'
        )
        ->selectRaw(
            $this->idRangoSql(
                'mora_actual.nivel_unico',
                $fechaReferencia
            ).' AS rango_mora_id'
        );
}

    public function filtrarSegmento(Builder $query, int $nivel, ?string $clase = null): void
    {
        $sql = 'EXISTS (SELECT 1 FROM ('.$this->evaluacionesSql().') e WHERE e.nivel = ?';
        $bindings = [$nivel];
        if ($clase !== null) {
            $sql .= ' AND e.codigo = ?';
            $bindings[] = $clase;
        }
        $query->whereRaw($sql.')', $bindings);
    }

    public function sinSegmentoSql(): string
    {
        return 'NOT EXISTS (SELECT 1 FROM ('.$this->evaluacionesSql().') e WHERE e.nivel IS NOT NULL)';
    }

    public function presentar(Deuda $deuda, ?string $padTipo): array
    {
        $evaluaciones = $deuda->evaluaciones_mora ?? [];
        $dias = $deuda->dias_mora;
        $clases = [];
        $segmentos = [];
        $motivoMora = $deuda->fecha_primera_vencida === null ? 'Falta el primer vencimiento informado.'
            : ($dias === null ? 'El primer vencimiento informado es futuro.' : null);
        foreach ($evaluaciones as $e) {
            $nivel = $e['nivel'];
            $segmento = $nivel === null ? null : [
                'nivel' => $nivel, 'nombre' => self::nombreSegmento($nivel),
                'dia_desde' => match ($nivel) {
                    1 => 0, 2 => $e['temprana_hasta'] + 1, 3 => $e['inicial_hasta'] + 1
                },
                'dia_hasta' => match ($nivel) {
                    1 => $e['temprana_hasta'], 2 => $e['inicial_hasta'], 3 => null
                },
            ];
            if ($segmento !== null) {
                $segmentos[$nivel] = ['nivel' => $nivel, 'nombre' => self::nombreSegmento($nivel)];
            }
            if ($e['clase_id'] !== null) {
                $clases[] = [
                    'id' => $e['clase_id'], 'codigo' => $e['codigo'], 'nombre' => $e['nombre'],
                    'pad_tipo' => $e['pad_tipo'], 'modo_codigos' => $e['modo_codigos'],
                    'codigos_regla' => $e['codigos_regla'], 'codigos_coincidentes' => $e['codigos_coincidentes'],
                    'version_regla' => $e['version_regla'], 'version_configuracion' => $e['version_configuracion'],
                    'origen_configuracion' => $e['origen_configuracion'],
                    'segmento' => $segmento, 'dias_mora' => $dias,
                    'motivo_sin_segmento' => $motivoMora ?? ($e['configuracion_id'] === null ? 'Falta una configuración de rangos aplicable.' : null),
                ];
            }
        }
        $faltantes = [];
        if (trim($padTipo ?? '') === '') {
            $faltantes[] = 'PADTIPO';
        }
        if (trim($deuda->tributos_informados ?? '') === '') {
            $faltantes[] = 'TRIBUTOS_DEUDA';
        }
        $motivo = null;
        if ($clases === []) {
            $motivo = $faltantes !== [] ? 'Faltan datos para clasificar: '.implode(', ', $faltantes).'.'
                : (ClasificacionDeudor::normalizar($deuda->tributos_informados) === []
                    ? 'Los tributos informados no contienen códigos numéricos válidos.'
                    : 'No hay una regla activa que coincida con el PADTIPO y los códigos informados.');
        }
        ksort($segmentos);

        return [
            'clasificaciones_deudor' => $clases,
            'segmentos_mora' => array_values($segmentos),
            'clasificacion_explicacion' => ['datos_faltantes' => $faltantes, 'motivo' => $motivo],
            'mora_explicacion' => [
                'fecha_base' => $deuda->fecha_primera_vencida?->format('Y-m-d'),
                'fecha_calculo' => now('America/Montevideo')->toDateString(),
                'usa_general_sin_clase' => $clases === [],
                'motivo' => $motivoMora ?? ($segmentos === [] ? 'Falta una configuración de rangos aplicable.' : null),
            ],
        ];
    }

    public static function nombreSegmento(int $nivel): string
    {
        return [1 => 'Temprana', 2 => 'Inicial', 3 => 'Tardía'][$nivel];
    }
}
