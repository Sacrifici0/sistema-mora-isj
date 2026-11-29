<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CorteMuestra;
use App\Models\Muestra;
use App\Services\Seguimiento\ComparacionCortes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Services\Seguimiento\SolicitarCorte;

/** Los cortes son evidencia: sin rutas de modificación ni de borrado. */
class CorteMuestraController extends Controller
{
    public function __construct(
        private readonly SolicitarCorte $solicitud,
        private readonly ComparacionCortes $comparacion
    ) {}
    public function index(Muestra $muestra): JsonResponse
    {
        $cortes = $muestra->cortes()->with('usuario:id,name')->orderByDesc('generado_en')->orderByDesc('id')->get();
        $indicadores = $this->comparacion->indicadores($cortes->pluck('id')->all());

        return response()->json(['data' => $cortes->map(fn (CorteMuestra $corte) => [
            'id' => $corte->id,
            'fecha_corte' => $corte->fecha_corte->format('Y-m-d'),
            'fecha_programada' => $corte->fecha_programada?->format('Y-m-d'),
            'tipo' => $corte->tipo,
            'usuario' => $corte->usuario?->name,
            'generado_en' => $corte->generado_en->toIso8601String(),
            'sincronizacion_en_curso' => $corte->sincronizacion_en_curso,
            'importaciones' => $corte->importaciones,
            'indicadores' => $indicadores[$corte->id] ?? null,
        ])]);
    }

    public function store(
    Request $request,
    Muestra $muestra
): JsonResponse {
    $solicitada = $this->solicitud->solicitar(
        $muestra->id,
        CorteMuestra::MANUAL,
        $request->user()->id
    );

    if (! $solicitada) {
        throw ValidationException::withMessages([
            'corte' =>
                'Ya hay una generación de corte en curso para esta muestra.',
        ]);
    }

    return response()->json([
        'data' => [
            'muestra_id' => $muestra->id,
            'estado_generacion_corte' =>
                Muestra::GENERACION_PENDIENTE,
        ],
    ], 202);
}

    public function comparacion(Request $request, Muestra $muestra): JsonResponse
    {
        $datos = $request->validate([
            'desde' => 'required|integer',
            'hasta' => 'required|integer|different:desde',
            'movimiento' => 'nullable|string|in:bajo,subio,sin_cambios,dejo_de_observarse,reaparecio,sin_dato',
            'page' => 'nullable|integer|min:1',
            'orden' => 'nullable|string|in:cm,variacion',
        ]);
        $desde = $muestra->cortes()->find($datos['desde']);
        $hasta = $muestra->cortes()->find($datos['hasta']);
        if (! $desde || ! $hasta) {
            throw ValidationException::withMessages(['desde' => 'Los cortes deben pertenecer a esta muestra.']);
        }
        if ($desde->generado_en->greaterThan($hasta->generado_en)) {
            throw ValidationException::withMessages(['hasta' => 'El segundo corte debe ser posterior al primero.']);
        }

        return response()->json($this->comparacion->comparar($desde, $hasta, $datos['movimiento'] ?? null, $datos['orden'] ?? 'cm'));
    }
}
