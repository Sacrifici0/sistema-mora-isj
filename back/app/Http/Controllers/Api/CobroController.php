<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cobros informados por la API institucional (facturas canceladas). Solo lectura:
 * no modifican saldos ni confirman pagos (eso pasa por la revisión de pendientes).
 * MOTIVO_ANULACION = PAGO es una factura cancelada por pago; otro motivo no es un pago.
 */
class CobroController extends Controller
{
    public const PAGO = 'PAGO';

    private const MENSAJES = [
        'integer' => 'El valor de :attribute debe ser un número entero.',
        'min' => 'El valor de :attribute debe ser mayor que cero.',
        'in' => 'El valor de :attribute no es válido.',
        'date_format' => 'La fecha debe tener el formato aaaa-mm-dd.',
        'after_or_equal' => 'La fecha hasta debe ser igual o posterior a la fecha desde.',
        'max' => 'La búsqueda admite hasta :max caracteres.',
    ];

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'q' => 'nullable|string|max:100',
            'fuente_id' => 'nullable|integer|min:1',
            'estado' => 'nullable|in:pago,otro',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde',
            'orden' => 'nullable|in:fecha,importe',
            'direccion' => 'nullable|in:asc,desc',
            'page' => 'nullable|integer|min:1',
        ], self::MENSAJES);

        $query = $this->base()
            ->when($filtros['q'] ?? null, function (Builder $q, string $texto) {
                $patron = '%'.addcslashes($texto, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('c.cm', 'ilike', $patron)
                    ->orWhere('c.numero_cobro', 'ilike', $patron)
                    ->orWhere('ct.nombre', 'ilike', $patron));
            })
            ->when($filtros['fuente_id'] ?? null, fn (Builder $q, int $fuente) => $q->where('c.fuente_id', $fuente))
            ->when(($filtros['estado'] ?? null) === 'pago', fn (Builder $q) => $q->where('c.motivo_anulacion', self::PAGO))
            ->when(($filtros['estado'] ?? null) === 'otro', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereNull('c.motivo_anulacion')->orWhere('c.motivo_anulacion', '!=', self::PAGO)))
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $fecha) => $q->where('c.fecha_cobro', '>=', $fecha))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $fecha) => $q->where('c.fecha_cobro', '<=', $fecha));

        // Solo suman las facturas canceladas por pago.
        $importeTotal = (clone $query)->where('c.motivo_anulacion', self::PAGO)->sum('c.importe_informado');
        $direccion = $filtros['direccion'] ?? 'desc';
        $filas = (($filtros['orden'] ?? 'fecha') === 'importe'
            ? $query->orderByRaw('c.importe_informado '.$direccion.' NULLS LAST')
            : $query->orderBy('c.fecha_cobro', $direccion)->orderByRaw('c.hora_cobro '.$direccion.' NULLS LAST'))
            ->orderByDesc('c.id')->paginate(25);

        return response()->json([
            'data' => collect($filas->items())->map(fn ($fila) => $this->fila($fila))->all(),
            'meta' => [
                'current_page' => $filas->currentPage(), 'last_page' => $filas->lastPage(), 'total' => $filas->total(),
                'from' => $filas->firstItem(), 'to' => $filas->lastItem(),
            ],
            'importe_total' => number_format((float) $importeTotal, 2, '.', ''),
            'fuentes' => DB::table('fuentes')->orderBy('nombre')->get(['id', 'nombre']),
        ])->header('Cache-Control', 'no-store');
    }

    public function show(int $cobro): JsonResponse
    {
        $fila = $this->base()->where('c.id', $cobro)->first();
        abort_if($fila === null, 404, 'No se encontró el cobro.');

        // Solo las incidencias: los datos crudos de la observación traen nombre y documento.
        $incidencias = DB::table('observaciones_cobros')->where('cobro_informado_id', $cobro)
            ->orderByDesc('id')->value('incidencias');
        $otros = DB::table('cobros_informados')->where('fuente_id', $fila->fuente_id)
            ->where('numero_cobro', $fila->numero_cobro)->where('fecha_cobro', $fila->fecha_cobro)
            ->where('cm', '!=', $fila->cm)->distinct()->count('cm');
        $gestiones = $fila->padron_id === null ? collect() : DB::table('acciones as a')
            ->join('deudas as d', 'd.id', '=', 'a.deuda_id')
            ->leftJoin('tipos_accion as t', 't.id', '=', 'a.tipo_accion_id')
            ->where('d.padron_id', $fila->padron_id)
            ->orderByDesc('a.fecha_hora')->orderByDesc('a.id')->limit(10)
            ->get(['a.id', 'a.fecha_hora', 'a.estado', 'a.respuesta', 't.nombre as tipo_accion']);

        return response()->json(array_merge($this->fila($fila), [
            'numero_padron' => $fila->numero_padron,
            'incidencias' => json_decode($incidencias ?? '[]', true),
            'otros_padrones' => $otros,
            'gestiones' => $gestiones->map(fn ($g) => [
                'id' => $g->id, 'fecha_hora' => $g->fecha_hora, 'estado' => $g->estado,
                'respuesta' => $g->respuesta, 'tipo_accion' => $g->tipo_accion,
                'anterior_al_cobro' => substr((string) $g->fecha_hora, 0, 10) <= $fila->fecha_cobro,
            ])->all(),
        ]))->header('Cache-Control', 'no-store');
    }

    private function base(): Builder
    {
        return DB::table('cobros_informados as c')
            ->join('fuentes as f', 'f.id', '=', 'c.fuente_id')
            ->leftJoin('padrones as p', 'p.id', '=', 'c.padron_id')
            ->leftJoin('contribuyentes as ct', 'ct.id', '=', 'p.contribuyente_id')
            ->select(['c.id', 'c.cm', 'c.numero_cobro', 'c.fecha_cobro', 'c.hora_cobro', 'c.importe_informado',
                'c.motivo_anulacion', 'c.padron_id', 'c.fuente_id', 'f.nombre as fuente', 'p.numero_padron',
                'ct.id as contribuyente_id', 'ct.nombre as contribuyente'])
            // deudas_padron_fuente_unique: como máximo una deuda por padrón y fuente.
            ->selectSub(DB::table('deudas as d')->whereColumn('d.padron_id', 'c.padron_id')
                ->whereColumn('d.fuente_id', 'c.fuente_id')->select('d.id')->limit(1), 'deuda_id');
    }

    private function fila(object $fila): array
    {
        return [
            'id' => $fila->id,
            'cm' => $fila->cm,
            'numero_cobro' => $fila->numero_cobro,
            'fecha_cobro' => $fila->fecha_cobro,
            'hora_cobro' => $fila->hora_cobro,
            'importe_informado' => $fila->importe_informado === null ? null : (string) $fila->importe_informado,
            'es_pago' => $fila->motivo_anulacion === self::PAGO,
            'motivo_anulacion' => $fila->motivo_anulacion,
            'fuente' => ['id' => $fila->fuente_id, 'nombre' => $fila->fuente],
            'padron_id' => $fila->padron_id,
            'deuda_id' => $fila->deuda_id,
            'contribuyente' => $fila->contribuyente_id ? ['id' => $fila->contribuyente_id, 'nombre' => $fila->contribuyente] : null,
        ];
    }
}
