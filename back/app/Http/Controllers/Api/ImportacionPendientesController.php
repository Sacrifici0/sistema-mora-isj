<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Models\Fuente;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ImportacionPendientesController extends Controller
{
    public function detener(Request $request, int $ejecucion, EjecucionesSincronizacion $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()) && $request->user()->tienePermiso('sincronizar'), 403);
        abort_unless(DB::table('ejecuciones_sincronizacion')->where('id', $ejecucion)->exists(), 404);

        return response()->json(['ejecucion' => $ejecuciones->detener($ejecucion, $request->user())])->header('Cache-Control', 'no-store');
    }

    public function incidencias(Request $request, int $ejecucion): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()), 403);
        abort_unless(DB::table('ejecuciones_sincronizacion')->where('id', $ejecucion)->exists(), 404);
        $filtros = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $filas = DB::table('observaciones_institucionales as o')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')
            ->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')
            ->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
            ->where('i.ejecucion_id', $ejecucion)->whereRaw('json_array_length(o.incidencias::json) > 0')
            ->orderBy('o.id')->paginate($filtros['per_page'] ?? 50, ['o.id', 'o.cm', 'o.resultado', 'o.incidencias', 'o.version_id', 'v.datos as datos_json', 'f.nombre as origen'])
            ->through(function ($fila) {
                $fila->incidencias = json_decode($fila->incidencias, true);

                return $fila;
            });

        return response()->json(['data' => $filas->items(), 'meta' => [
            'current_page' => $filas->currentPage(), 'last_page' => $filas->lastPage(),
            'per_page' => $filas->perPage(), 'total' => $filas->total(),
            'from' => $filas->firstItem(), 'to' => $filas->lastItem(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request, EjecucionesSincronizacion $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()), 403);

        return response()->json([
            'historial' => $ejecuciones->historial(),
            'limite_maximo' => ImportadorPendientes::LIMITE_MAXIMO,
            // Clave pública de la aplicación Reverb; nunca su secreto.
            'websocket_key' => config('broadcasting.connections.reverb.key'),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, EjecucionesSincronizacion $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()) && $request->user()->tienePermiso('sincronizar'), 403);
        $datos = $request->validate([
            'limite_por_origen' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.ImportadorPendientes::LIMITE_MAXIMO],
            'fecha_desde' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'origenes' => ['sometimes', 'array', 'min:1'],
            'origenes.*' => ['string', 'distinct', Rule::in(Fuente::INSTITUCIONALES)],
        ], [
            'integer' => 'El límite por origen debe ser un número entero.',
            'limite_por_origen.min' => 'El límite por origen debe ser al menos :min.',
            'limite_por_origen.max' => 'El límite por origen no puede superar :max.',
            'date_format' => 'La fecha debe tener formato AAAA-MM-DD.',
            'before_or_equal' => 'La fecha desde no puede ser posterior a hoy.',
            'origenes.array' => 'Seleccioná al menos un origen.', 'origenes.min' => 'Seleccioná al menos un origen.',
            'origenes.*' => 'El origen seleccionado no es válido.',
        ]);
        $resultado = $ejecuciones->iniciar($request->user(), $datos['limite_por_origen'] ?? null,
            $datos['fecha_desde'] ?? null, $datos['origenes'] ?? Fuente::INSTITUCIONALES);

        return response()->json([
            'message' => $resultado['nueva'] ? 'Importación de pendientes encolada.' : 'Ya hay una importación en curso.',
            'ejecucion' => $resultado['ejecucion'],
        ], $resultado['nueva'] ? 202 : 409)->header('Cache-Control', 'no-store');
    }

    public function reintentar(Request $request, int $ejecucion, EjecucionesSincronizacion $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()) && $request->user()->tienePermiso('sincronizar'), 403);
        $resultado = $ejecuciones->reintentar($ejecucion, $request->user());

        return response()->json(['message' => $resultado['nueva'] ? 'Reintento encolado.' : 'Ya hay una importación en curso.',
            'ejecucion' => $resultado['ejecucion']], $resultado['nueva'] ? 202 : 409);
    }
}
