<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Padron;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CobrosPadronController extends Controller
{
    public function __invoke(Request $request, Padron $padron): JsonResponse
    {
        abort_unless($request->user()->estado === 'activo', 403);
        $request->validate(['page' => 'sometimes|integer|min:1'], [
            'integer' => 'La página debe ser un número entero.', 'min' => 'La página debe ser mayor que cero.',
        ]);
        $fuente = $padron->fuente_id ? DB::table('fuentes')->find($padron->fuente_id, ['id', 'nombre']) : null;
        $query = DB::table('cobros_informados as c')->where('c.fuente_id', $padron->fuente_id)
            ->where('c.cm', $padron->cm)->select(['c.id', 'c.numero_cobro', 'c.fecha_cobro', 'c.hora_cobro',
                'c.importe_informado', 'c.ultima_consulta_en', 'c.padron_id', 'c.motivo_anulacion'])
            ->selectSub(DB::table('observaciones_cobros as o')->whereColumn('o.cobro_informado_id', 'c.id')
                ->orderByDesc('o.id')->select('o.incidencias')->limit(1), 'incidencias')
            ->selectSub(DB::table('cobros_informados as otros')->whereColumn('otros.fuente_id', 'c.fuente_id')
                ->whereColumn('otros.numero_cobro', 'c.numero_cobro')->whereColumn('otros.fecha_cobro', 'c.fecha_cobro')
                ->whereColumn('otros.cm', '!=', 'c.cm')->selectRaw('COUNT(DISTINCT otros.cm)'), 'otros_padrones');
        $filas = $query->orderByDesc('c.fecha_cobro')->orderByRaw('c.hora_cobro DESC NULLS LAST')->orderByDesc('c.id')->paginate(10);
        $filas->getCollection()->transform(function ($fila) use ($padron) {
            $fila->importe_informado = $fila->importe_informado === null ? null : (string) $fila->importe_informado;
            $fila->incidencias = json_decode($fila->incidencias ?? '[]', true);
            $fila->otros_padrones = (int) $fila->otros_padrones;
            $fila->vinculacion_pendiente = $fila->padron_id !== $padron->id;
            unset($fila->padron_id);

            return $fila;
        });
        $ultima = DB::table('importaciones_cobros')->where('fuente_id', $padron->fuente_id)->orderByDesc('id')
            ->first(['fecha_desde', 'fecha_hasta', 'fecha_inicio', 'fecha_fin', 'estado', 'provisional']);
        $observacion = DB::table('observaciones_cobros as o')->join('importaciones_cobros as i', 'i.id', '=', 'o.importacion_id')
            ->where('i.fuente_id', $padron->fuente_id)
            ->whereRaw("o.datos->>'CM' ~ '^[0-9]+$'")
            ->whereRaw("COALESCE(NULLIF(ltrim(o.datos->>'CM', '0'), ''), '0') = ?", [$padron->cm])
            ->orderByDesc('o.id')->first(['o.consultado_en', 'o.resultado', 'o.incidencias']);
        if ($observacion) {
            $observacion->incidencias = json_decode($observacion->incidencias, true);
        }

        return response()->json([
            'data' => $filas->items(), 'current_page' => $filas->currentPage(), 'last_page' => $filas->lastPage(), 'total' => $filas->total(),
            'fuente' => $fuente, 'ultima_consulta_origen' => $ultima, 'ultima_observacion_padron' => $observacion,
        ])->header('Cache-Control', 'no-store');
    }
}
