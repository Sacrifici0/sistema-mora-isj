<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ConsultarCobrosSeguimiento;
use App\Models\ConsultaCobrosSeguimiento;
use App\Models\CorteMuestra;
use App\Models\Muestra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Services\Seguimiento\IndicadoresCobrosSeguimiento;
use App\Services\Seguimiento\PeriodoInstitucionalSeguimiento;
use App\Services\Reportes\ResumenCobrosPeriodo;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ConsultaCobrosSeguimientoController extends Controller
{

    public function __construct(
    private readonly IndicadoresCobrosSeguimiento $indicadores,
    private readonly PeriodoInstitucionalSeguimiento $periodos
) {}

    public function show(
    Request $request,
    Muestra $muestra
): JsonResponse {
    [$desde, $hasta] = $this->validarCortes(
        $request,
        $muestra
    );

    $consulta = $this->consultaPeriodo($desde, $hasta);

    return response()->json([
        'data' => $consulta ? $this->respuesta($consulta) : null,
        'periodos_institucionales' => $this->periodos->calcular($desde, $hasta),
    ])->header('Cache-Control', 'no-store');
}

    public function exportar(Request $request, Muestra $muestra, ResumenCobrosPeriodo $reporte): BinaryFileResponse
    {
        [$desde, $hasta] = $this->validarCortes($request, $muestra);
        $consulta = $this->consultaPeriodo($desde, $hasta);
        if ($consulta?->completada()) {
            $datos = $this->respuesta($consulta);
        } else {
            $periodos = $this->periodos->calcular($desde, $hasta);
            abort_if(collect($periodos)->contains('estado', 'disponible'), 409, 'La consulta de cobros debe estar completada para exportar el resumen.');
            $datos = [
                'periodos_institucionales' => $periodos,
                'importaciones' => collect(),
                'indicadores' => $this->indicadores->calcularParaCortes($desde, $hasta, $periodos),
            ];
        }
        $ruta = tempnam(sys_get_temp_dir(), 'resumen-cobros-');
        try {
            $reporte->generar($ruta, $muestra, $desde, $hasta, $datos);
            return response()->download($ruta, "Resumen-cobros-{$muestra->id}-{$desde->id}-{$hasta->id}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            unlink($ruta);
            throw $e;
        }
    }

    private function consultaPeriodo(CorteMuestra $desde, CorteMuestra $hasta): ?ConsultaCobrosSeguimiento
    {
        return ConsultaCobrosSeguimiento::query()
        ->where('corte_desde_id', $desde->id)
        ->where('corte_hasta_id', $hasta->id)
        ->where(
            'version_criterio_temporal',
            ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL
        )
        ->first();

    }

    public function store(
    Request $request,
    Muestra $muestra
): JsonResponse {
    [$desde, $hasta] = $this->validarCortes(
        $request,
        $muestra
    );

    $periodos = $this->periodos->calcular(
        $desde,
        $hasta
    );

    $disponibles = collect($periodos)
        ->filter(fn ($periodo) =>
            $periodo['estado'] === 'disponible'
        );

    if ($disponibles->isEmpty()) {
        throw ValidationException::withMessages([
            'periodo' =>
                'No existen nuevas referencias institucionales '
                .'válidas entre los cortes seleccionados.',
        ]);
    }

    $fechaDesde = $disponibles->min('fecha_desde');

    $fechaHasta = $disponibles->max(
        'fecha_hasta_exclusiva'
    );

    $consulta = DB::transaction(function () use (
        $request,
        $muestra,
        $desde,
        $hasta,
        $fechaDesde,
        $fechaHasta,
        $periodos
    ) {
        Muestra::query()
            ->lockForUpdate()
            ->findOrFail($muestra->id);

        $version = ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL;

$consultaAnteriorActiva = ConsultaCobrosSeguimiento::query()
    ->where('corte_desde_id', $desde->id)
    ->where('corte_hasta_id', $hasta->id)
    ->where('version_criterio_temporal', '!=', $version)
    ->whereIn('estado', [
        ConsultaCobrosSeguimiento::PENDIENTE,
        ConsultaCobrosSeguimiento::PROCESANDO,
    ])
    ->exists();

if ($consultaAnteriorActiva) {
    throw ValidationException::withMessages([
        'consulta' =>
            'Existe una consulta anterior en procesamiento.',
    ]);
}

$consulta = ConsultaCobrosSeguimiento::query()
    ->where('corte_desde_id', $desde->id)
    ->where('corte_hasta_id', $hasta->id)
    ->where('version_criterio_temporal', $version)
    ->lockForUpdate()
    ->first();

if ($consulta && in_array(
    $consulta->estado,
    [
        ConsultaCobrosSeguimiento::PENDIENTE,
        ConsultaCobrosSeguimiento::PROCESANDO,
    ],
    true
)) {
    return $consulta;
}

if ($consulta && $consulta->completada()) {
    return $consulta;
}
        $atributos = [
            'usuario_id' => $request->user()->id,

            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,

            'periodos_institucionales' => $periodos,

            'version_criterio_temporal' =>
                ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL,

            'estado' =>
                ConsultaCobrosSeguimiento::PENDIENTE,

            'solicitada_en' => now(),
            'iniciada_en' => null,
            'finalizada_en' => null,

            'importacion_geo_id' => null,
            'importacion_sucive_id' => null,

            'error' => null,
        ];

        if ($consulta) {
            $consulta->update($atributos);
        } else {
            $consulta = ConsultaCobrosSeguimiento::create([
                ...$atributos,
                'corte_desde_id' => $desde->id,
                'corte_hasta_id' => $hasta->id,
            ]);
        }

        ConsultarCobrosSeguimiento::dispatch(
            $consulta->id
        )
            ->onConnection('seguimiento')
            ->onQueue('seguimiento')
            ->beforeCommit();

        return $consulta;
    });

    return response()->json([
        'data' => $this->respuesta($consulta),
    ], $consulta->completada() ? 200 : 202)
        ->header('Cache-Control', 'no-store');
}

    private function validarCortes(
        Request $request,
        Muestra $muestra
    ): array {
        $datos = $request->validate([
            'desde' => 'required|integer',
            'hasta' => 'required|integer|different:desde',
        ]);

        if (!$muestra->generacionCompletada()) {
            throw ValidationException::withMessages([
                'muestra' =>
                    'La generación de la muestra no ha finalizado.',
            ]);
        }

        $desde = $muestra->cortes()->find($datos['desde']);
        $hasta = $muestra->cortes()->find($datos['hasta']);

        if (!$desde || !$hasta) {
            throw ValidationException::withMessages([
                'desde' =>
                    'Los cortes deben pertenecer a esta muestra.',
            ]);
        }

        if (!$hasta->generado_en->greaterThan(
            $desde->generado_en
        )) {
            throw ValidationException::withMessages([
                'hasta' =>
                    'El segundo corte debe ser posterior al primero.',
            ]);
        }

        return [$desde, $hasta];
    }

    private function respuesta(
        ConsultaCobrosSeguimiento $consulta
    ): array {
        $ids = array_filter([
            $consulta->importacion_geo_id,
            $consulta->importacion_sucive_id,
        ]);

        $importaciones = DB::table('importaciones_cobros as i')
            ->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
            ->whereIn('i.id', $ids)
            ->get([
                'i.id',
                'f.nombre as fuente',
                'i.estado',
                'i.provisional',
                'i.resumen',
                'i.fecha_inicio',
                'i.fecha_fin',
            ])
            ->map(fn ($importacion) => [
                'id' => $importacion->id,
                'fuente' => $importacion->fuente,
                'estado' => $importacion->estado,
                'provisional' =>
                    (bool) $importacion->provisional,
                'resumen' => $importacion->resumen
                    ? json_decode($importacion->resumen, true)
                    : null,
                'fecha_inicio' => $importacion->fecha_inicio,
                'fecha_fin' => $importacion->fecha_fin,
            ]);

        $coberturaCompleta =
            $consulta->completada()
            && $importaciones->count() === 2
            && $importaciones->every(
                fn ($i) =>
                    $i['estado'] === 'ok'
                    && !$i['provisional']
            );

        return [
            'id' => $consulta->id,
            'corte_desde_id' => $consulta->corte_desde_id,
            'corte_hasta_id' => $consulta->corte_hasta_id,
            'estado' => $consulta->estado,
            'fecha_desde' =>
                $consulta->fecha_desde->toDateString(),
            'fecha_hasta_exclusiva' =>
                $consulta->fecha_hasta->toDateString(),
            'solicitada_en' =>
                $consulta->solicitada_en?->toIso8601String(),
            'iniciada_en' =>
                $consulta->iniciada_en?->toIso8601String(),
            'finalizada_en' =>
                $consulta->finalizada_en?->toIso8601String(),
            'error' => $consulta->error,
            'cobertura_completa' => $coberturaCompleta,
            'importaciones' => $importaciones,
            'indicadores' => $this->indicadores->calcular($consulta),

'version_criterio_temporal' =>
    $consulta->version_criterio_temporal,

'periodos_institucionales' =>
    $consulta->periodos_institucionales,
        ];
    }
}
