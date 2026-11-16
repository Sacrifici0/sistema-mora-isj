<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Padron;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HistorialPendientesController extends Controller
{
    public function __invoke(Request $request, Padron $padron): JsonResponse
    {
        abort_unless($request->user()->estado === 'activo', 403);
        $request->validate(['page' => 'sometimes|integer|min:1'], [
            'integer' => 'La página debe ser un número entero.', 'min' => 'La página debe ser mayor que cero.',
        ]);
        $filas = DB::table('observaciones_institucionales as o')
            ->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')
            ->where('i.fuente_id', $padron->fuente_id)->where('o.cm', $padron->cm)
            ->whereIn('i.endpoint', ['facturas/pendientes', 'sucive/facturas/pendientes'])
            ->orderByDesc('o.id')->paginate(10, [
                'o.id', 'o.version_id', 'o.importacion_id', 'o.resultado', 'o.incidencias',
                'i.ejecucion_id', 'i.fecha_inicio as fecha', 'i.endpoint', 'i.parcial',
                'i.documentos_ficticios', 'v.datos as datos_json',
            ]);
        $filas->through(function ($fila) {
            $fila->incidencias = json_decode($fila->incidencias, true);

            return $fila;
        });

        // El JSON se entrega como texto para no redondear su evidencia numérica en PHP o JavaScript.
        return response()->json([
            'data' => $filas->items(), 'current_page' => $filas->currentPage(),
            'last_page' => $filas->lastPage(), 'total' => $filas->total(),
        ])->header('Cache-Control', 'no-store');
    }
}
