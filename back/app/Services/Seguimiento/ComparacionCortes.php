<?php

namespace App\Services\Seguimiento;

use App\Models\CorteMuestra;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compara dos cortes de una misma muestra. Muestra qué cambió, no por qué:
 * no hay grupo de control, y los importes pueden duplicarse por convenios (DOM-07).
 */
class ComparacionCortes
{
    /** Todo CASE usa valores fijos; nada procede de parámetros HTTP. */
    private const MOVIMIENTO_SQL = "CASE
        WHEN a.estado_observacion = 'sin_referencia'
            OR b.estado_observacion = 'sin_referencia'
            THEN 'sin_dato'

        WHEN a.estado_observacion = 'no_observada'
            AND b.estado_observacion = 'no_observada'
            THEN 'sin_dato'

        WHEN b.estado_observacion = 'no_observada'
            THEN 'dejo_de_observarse'

        WHEN a.estado_observacion = 'no_observada'
            THEN 'reaparecio'

        WHEN a.importe_vencido IS NULL
            OR b.importe_vencido IS NULL
            THEN 'sin_dato'

        WHEN b.importe_vencido < a.importe_vencido
            THEN 'bajo'

        WHEN b.importe_vencido > a.importe_vencido
            THEN 'subio'

        ELSE 'sin_cambios'
    END";

    private const MOVIMIENTOS = ['bajo', 'subio', 'sin_cambios', 'dejo_de_observarse', 'reaparecio', 'sin_dato'];

    private const COMPARABLE_SQL = "
    a.estado_observacion = 'observada'
    AND b.estado_observacion = 'observada'
    AND a.importe_vencido IS NOT NULL
    AND b.importe_vencido IS NOT NULL
";
    /** La deuda de un padrón que dejó de observarse no se suma: su importe quedó congelado. */
    public function indicadores(array $corteIds): Collection
    {
        return DB::table('corte_padrones')->whereIn('corte_id', $corteIds)->groupBy('corte_id')
            ->selectRaw("corte_id, COUNT(*) AS padrones,
                COUNT(*) FILTER (WHERE estado_observacion = 'observada') AS observados,
                COUNT(*) FILTER (WHERE estado_observacion = 'no_observada') AS no_observados,
                COUNT(*) FILTER (WHERE estado_observacion = 'sin_referencia') AS sin_referencia,
                COUNT(*) FILTER (WHERE confirmacion_pago IS NOT NULL) AS pagos_confirmados,
                COUNT(*) FILTER (WHERE revision_abierta) AS en_revision,
                SUM(importe_vencido) FILTER (WHERE estado_observacion <> 'no_observada') AS deuda_informada,
                COUNT(*) FILTER (WHERE importe_vencido IS NULL AND estado_observacion <> 'no_observada') AS sin_importe,
                COUNT(*) FILTER (WHERE nivel_segmento = 1 AND estado_observacion <> 'no_observada') AS temprana,
                COUNT(*) FILTER (WHERE nivel_segmento = 2 AND estado_observacion <> 'no_observada') AS inicial,
                COUNT(*) FILTER (WHERE nivel_segmento = 3 AND estado_observacion <> 'no_observada') AS tardia,
                COUNT(*) FILTER (WHERE nivel_segmento IS NULL AND estado_observacion <> 'no_observada') AS sin_segmento")
            ->get()
            ->keyBy('corte_id')
            ->map(fn ($fila) => [
                'padrones' => (int) $fila->padrones,
                'observados' => (int) $fila->observados,
                'no_observados' => (int) $fila->no_observados,
                'sin_referencia' => (int) $fila->sin_referencia,
                'pagos_confirmados' => (int) $fila->pagos_confirmados,
                'en_revision' => (int) $fila->en_revision,
                'deuda_informada' => $fila->deuda_informada,
                'sin_importe' => (int) $fila->sin_importe,
                'segmentos' => [
                    'temprana' => (int) $fila->temprana,
                    'inicial' => (int) $fila->inicial,
                    'tardia' => (int) $fila->tardia,
                    'sin_segmento' => (int) $fila->sin_segmento,
                ],
            ]);
    }

    public function comparar(
    CorteMuestra $desde,
    CorteMuestra $hasta,
    ?string $movimiento = null,
    string $orden = 'cm'
): array {
    $indicadores = $this->indicadores([
        $desde->id,
        $hasta->id,
    ]);

    $deudaComparable = $this->deudaComparable(
        $desde,
        $hasta
    );

    return [
        'desde' => [
            'id' => $desde->id,
            'fecha_corte' =>
                $desde->fecha_corte->format('Y-m-d'),
            'indicadores' =>
                $indicadores[$desde->id] ?? null,
        ],

        'hasta' => [
            'id' => $hasta->id,
            'fecha_corte' =>
                $hasta->fecha_corte->format('Y-m-d'),
            'indicadores' =>
                $indicadores[$hasta->id] ?? null,
        ],

        ...$deudaComparable,

        'movimientos' =>
            $this->movimientos($desde, $hasta),

        'transiciones' =>
            $this->transiciones($desde, $hasta),

        'gestiones' =>
            $this->gestiones($desde, $hasta),

        'efectividad' =>
            $this->efectividad($desde, $hasta),

        'avisos' =>
            $this->avisos($desde, $hasta),

        'detalle' =>
            $this->detalle(
                $desde,
                $hasta,
                $movimiento,
                $orden
            ),
    ];
}

  private function deudaComparable(
    CorteMuestra $desde,
    CorteMuestra $hasta
): array {
    $fila = $this->pares($desde, $hasta)
        ->whereRaw(self::COMPARABLE_SQL)
        ->selectRaw('
            COUNT(*) AS padrones_comparables,
            SUM(a.importe_vencido) AS deuda_comparable_desde,
            SUM(b.importe_vencido) AS deuda_comparable_hasta,
            SUM(b.importe_vencido - a.importe_vencido)
                AS diferencia_deuda
        ')
        ->first();

    return [
        'padrones_comparables' =>
            (int) $fila->padrones_comparables,

        'deuda_comparable_desde' =>
            $fila->deuda_comparable_desde,

        'deuda_comparable_hasta' =>
            $fila->deuda_comparable_hasta,

        'diferencia_deuda' =>
            $fila->diferencia_deuda,
    ];
}

    private function pares(CorteMuestra $desde, CorteMuestra $hasta)
    {
        return DB::table('corte_padrones as a')
            ->join('corte_padrones as b', fn ($j) => $j->on('b.padron_id', '=', 'a.padron_id')->where('b.corte_id', $hasta->id))
            ->where('a.corte_id', $desde->id);
    }

    /** Límites del período: gestiones posteriores al primer corte y hasta el segundo inclusive. */
    private function periodo(CorteMuestra $desde, CorteMuestra $hasta): array
    {
        // acciones.fecha_hora no tiene zona y se guarda con la de la aplicación.
        return [$desde->generado_en->format('Y-m-d H:i:s'), $hasta->generado_en->format('Y-m-d H:i:s')];
    }

    private function movimientos(CorteMuestra $desde, CorteMuestra $hasta): array
    {
        $filas = $this->pares($desde, $hasta)
            ->selectRaw('('.self::MOVIMIENTO_SQL.') AS movimiento,
                EXISTS (SELECT 1 FROM acciones ac JOIN deudas d ON d.id = ac.deuda_id
                    WHERE d.padron_id = a.padron_id AND ac.fecha_hora > ? AND ac.fecha_hora <= ?) AS gestionado,
                COUNT(*) AS padrones', $this->periodo($desde, $hasta))
            ->groupBy('movimiento', 'gestionado')
            ->get();

        $grupo = fn (bool $gestionado) => collect(self::MOVIMIENTOS)->mapWithKeys(fn ($m) => [
            $m => (int) ($filas->first(fn ($f) => $f->movimiento === $m && (bool) $f->gestionado === $gestionado)?->padrones ?? 0),
        ])->all();

        return ['gestionados' => $grupo(true), 'no_gestionados' => $grupo(false)];
    }

    /** Sin los que dejaron de observarse: su segmento se calcularía sobre una deuda congelada. */
    private function transiciones(CorteMuestra $desde, CorteMuestra $hasta): array
    {
        return $this->pares($desde, $hasta)
            ->where('a.estado_observacion', '<>', 'no_observada')
            ->where('b.estado_observacion', '<>', 'no_observada')
            ->selectRaw('a.nivel_segmento AS desde, b.nivel_segmento AS hasta, COUNT(*) AS padrones')
            ->groupBy('a.nivel_segmento', 'b.nivel_segmento')
            ->get()
            ->map(fn ($f) => [
                'desde' => $f->desde === null ? null : (int) $f->desde,
                'hasta' => $f->hasta === null ? null : (int) $f->hasta,
                'padrones' => (int) $f->padrones,
            ])->all();
    }

    private function gestiones(CorteMuestra $desde, CorteMuestra $hasta): array
    {
        [$inicio, $fin] = $this->periodo($desde, $hasta);
        $base = DB::table('acciones as ac')
            ->join('deudas as d', 'd.id', '=', 'ac.deuda_id')
            ->join('muestra_padron as mp', fn ($j) => $j->on('mp.padron_id', '=', 'd.padron_id')->where('mp.muestra_id', $desde->muestra_id))
            ->where('ac.fecha_hora', '>', $inicio)->where('ac.fecha_hora', '<=', $fin);

        $totales = (clone $base)
            ->selectRaw('COUNT(*) AS total, COUNT(*) FILTER (WHERE ac.hubo_respuesta) AS con_respuesta, COUNT(DISTINCT d.padron_id) AS padrones')
            ->first();

        return [
            'total' => (int) $totales->total,
            'con_respuesta' => (int) $totales->con_respuesta,
            'padrones' => (int) $totales->padrones,
            'por_tipo' => (clone $base)
                ->join('tipos_accion as t', 't.id', '=', 'ac.tipo_accion_id')
                ->groupBy('t.id', 't.nombre')->orderByDesc('total')->orderBy('t.nombre')
                ->selectRaw('t.nombre, COUNT(*) AS total, COUNT(*) FILTER (WHERE ac.hubo_respuesta) AS con_respuesta')
                ->get()
                ->map(fn ($f) => ['nombre' => $f->nombre, 'total' => (int) $f->total, 'con_respuesta' => (int) $f->con_respuesta])
                ->all(),
        ];
    }

    /**
     * Movimiento de la deuda de los padrones que recibieron cada tipo de acción en el período.
     * Un padrón con varios tipos cuenta en cada uno: los grupos se superponen y no prueban causa.
     */
    private function efectividad(CorteMuestra $desde, CorteMuestra $hasta): array
    {
        [$inicio, $fin] = $this->periodo($desde, $hasta);
        $gestionados = DB::table('acciones as ac')->join('deudas as d', 'd.id', '=', 'ac.deuda_id')
            ->where('ac.fecha_hora', '>', $inicio)->where('ac.fecha_hora', '<=', $fin)
            ->distinct()->select('d.padron_id', 'ac.tipo_accion_id');

        return $this->pares($desde, $hasta)
            ->joinSub($gestionados, 'g', 'g.padron_id', '=', 'a.padron_id')
            ->join('tipos_accion as t', 't.id', '=', 'g.tipo_accion_id')
            ->groupBy('t.id', 't.nombre')->orderByDesc('padrones')->orderBy('t.nombre')
            ->selectRaw("t.nombre, COUNT(*) AS padrones,
                COUNT(*) FILTER (WHERE (".self::MOVIMIENTO_SQL.") = 'bajo') AS bajo,
                COUNT(*) FILTER (WHERE (".self::MOVIMIENTO_SQL.") = 'subio') AS subio,
                SUM(b.importe_vencido - a.importe_vencido)
    FILTER (WHERE ".self::COMPARABLE_SQL.")
    AS variacion_deuda")
            ->get()
            ->map(fn ($f) => [
                'nombre' => $f->nombre, 'padrones' => (int) $f->padrones, 'bajo' => (int) $f->bajo,
                'subio' => (int) $f->subio, 'variacion_deuda' => $f->variacion_deuda,
            ])->all();
    }

    private function avisos(CorteMuestra $desde, CorteMuestra $hasta): array
    {
        $avisos = [];
        $reglasDistintas = $this->pares($desde, $hasta)->whereRaw(
            "jsonb_path_query_array(a.evaluaciones, '$[*].version_configuracion') IS DISTINCT FROM jsonb_path_query_array(b.evaluaciones, '$[*].version_configuracion')
             OR jsonb_path_query_array(a.evaluaciones, '$[*].version_regla') IS DISTINCT FROM jsonb_path_query_array(b.evaluaciones, '$[*].version_regla')"
        )->exists();
        if ($reglasDistintas) {
            $avisos[] = 'Las reglas de mora cambiaron entre estos cortes: un cambio de segmento puede deberse a la regla y no a la situación del padrón.';
        }
        if ($desde->importaciones !== [] && array_column($desde->importaciones, 'id') === array_column($hasta->importaciones, 'id')) {
            $avisos[] = 'Ambos cortes usan la misma importación institucional: no hubo datos nuevos entre ellos.';
        }
        if ($desde->sincronizacion_en_curso || $hasta->sincronizacion_en_curso) {
            $avisos[] = 'Uno de los cortes se generó durante una sincronización: puede combinar datos anteriores y nuevos.';
        }

        return $avisos;
    }

    /** Con orden «variacion» la primera página trae los padrones cuya deuda más cambió, para muestras grandes. */
    private function detalle(CorteMuestra $desde, CorteMuestra $hasta, ?string $movimiento, string $orden = 'cm'): LengthAwarePaginator
    {
        return $this->pares($desde, $hasta)
            ->join('padrones as p', 'p.id', '=', 'a.padron_id')
            ->leftJoin('contribuyentes as c', 'c.id', '=', 'p.contribuyente_id')
            ->when($movimiento, fn ($q) => $q->whereRaw('('.self::MOVIMIENTO_SQL.') = ?', [$movimiento]))
            ->selectRaw('a.padron_id, p.cm, p.contribuyente_id, c.nombre AS contribuyente,
                a.importe_vencido AS importe_desde, b.importe_vencido AS importe_hasta,
                a.dias_mora AS dias_desde, b.dias_mora AS dias_hasta,
                a.nivel_segmento AS nivel_desde, b.nivel_segmento AS nivel_hasta,
                a.estado_observacion AS estado_desde, b.estado_observacion AS estado_hasta,
                a.estado_deuda AS estado_deuda_desde, b.estado_deuda AS estado_deuda_hasta,
                a.revision_abierta AS revision_desde, b.revision_abierta AS revision_hasta,
                a.confirmacion_pago AS confirmacion_desde, b.confirmacion_pago AS confirmacion_hasta,
                ('.self::MOVIMIENTO_SQL.') AS movimiento')
            ->when($orden === 'variacion', fn ($q) =>
    $q->orderByRaw(
        'CASE WHEN '.self::COMPARABLE_SQL.'
            THEN ABS(b.importe_vencido - a.importe_vencido)
            ELSE NULL
        END DESC NULLS LAST'
    )
)
            ->orderBy('p.cm')->orderBy('a.padron_id')
            ->paginate(25)->appends(request()->query())->through(function ($fila) {
                $fila->confirmacion_desde = $fila->confirmacion_desde ? json_decode($fila->confirmacion_desde, true) : null;
                $fila->confirmacion_hasta = $fila->confirmacion_hasta ? json_decode($fila->confirmacion_hasta, true) : null;

                return $fila;
            });
    }
}
