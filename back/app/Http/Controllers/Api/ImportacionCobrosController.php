<?php

namespace App\Http\Controllers\Api;

use Illuminate\Validation\Rule;
use App\Models\Fuente;
use App\Http\Controllers\Controller;
use App\Services\Sincronizacion\EjecucionesCobros;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ImportacionCobrosController extends Controller
{
    public function index(Request $request, EjecucionesCobros $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()), 403);
        $hoy = CarbonImmutable::today('America/Montevideo');

        return response()->json(['historial' => $ejecuciones->historial(), 'cobertura' => $ejecuciones->cobertura(),
            'carga_prueba_id' => $ejecuciones->ultimaCargaPrueba(),
            'websocket_key' => config('broadcasting.connections.reverb.key'),
            'sugerencia' => ['desde' => $hoy->subDays(7)->toDateString(), 'hasta' => $hoy->toDateString(),
                'desde_30' => $hoy->subDays(30)->toDateString(), 'hasta_maximo' => $hoy->addDay()->toDateString(), 'dias_reconsulta' => 3],
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, EjecucionesCobros $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()) && $request->user()->tienePermiso('sincronizar'), 403);
        $datos = $request->validate([
            'modo' => 'required|in:cartera,manual,actualizar,reintentar',
            'carga_prueba_id' => 'required_if:modo,cartera|integer|exists:ejecuciones_sincronizacion,id',
            'origen' => ['required_unless:modo,reintentar', Rule::in(['ambos', ...Fuente::INSTITUCIONALES])],
            'desde' => 'required_if:modo,manual|date_format:Y-m-d',
            'hasta' => 'required_if:modo,manual|date_format:Y-m-d|after:desde|before_or_equal:'.CarbonImmutable::tomorrow('America/Montevideo')->toDateString(),
            'dias_reconsulta' => 'sometimes|integer|min:0|max:30',
            'ejecucion_id' => 'required_if:modo,reintentar|integer|exists:ejecuciones_cobros,id',
        ], [
            'required' => 'El campo :attribute es obligatorio.', 'required_if' => 'El campo :attribute es obligatorio para este modo.',
            'required_unless' => 'Seleccioná un origen.', 'in' => 'El valor de :attribute no es válido.',
            'date_format' => 'La fecha debe tener formato AAAA-MM-DD.', 'after' => 'La fecha final debe ser posterior a la inicial.',
            'before_or_equal' => 'La fecha final no puede superar mañana (límite exclusivo).',
            'integer' => 'El campo :attribute debe ser un número entero.', 'min' => 'El campo :attribute debe ser al menos :min.',
            'max' => 'El campo :attribute no puede superar :max.', 'exists' => 'La ejecución seleccionada no existe.',
        ], ['modo' => 'modo', 'origen' => 'origen', 'desde' => 'fecha inicial', 'hasta' => 'fecha final',
            'dias_reconsulta' => 'días de reconsulta', 'ejecucion_id' => 'ejecución', 'carga_prueba_id' => 'carga de prueba']);
        if ($datos['modo'] === 'manual' && CarbonImmutable::parse($datos['desde'])->diffInDays(CarbonImmutable::parse($datos['hasta'])) > 366) {
            throw ValidationException::withMessages(['desde' => 'Importá un máximo de 366 días por ejecución.']);
        }
        $resultado = $ejecuciones->iniciar($request->user(), $datos);

        return response()->json($resultado + ['message' => $resultado['nueva'] ? 'Importación de cobros encolada.' : 'Ya hay una importación de cobros activa.'],
            $resultado['nueva'] ? 202 : 409)->header('Cache-Control', 'no-store');
    }

    public function incidencias(Request $request, int $ejecucion): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()), 403);
        abort_unless(DB::table('ejecuciones_cobros')->where('id', $ejecucion)->exists(), 404);
        $request->validate(['page' => 'sometimes|integer|min:1'], ['integer' => 'La página debe ser un entero.', 'min' => 'La página debe ser mayor que cero.']);
        $filas = DB::table('observaciones_cobros as o')->join('importaciones_cobros as i', 'i.id', '=', 'o.importacion_id')
            ->join('fuentes as f', 'f.id', '=', 'i.fuente_id')->where('i.ejecucion_id', $ejecucion)
            ->whereRaw('json_array_length(o.incidencias) > 0')->orderBy('o.id')
            ->select(['o.id', 'o.resultado', 'o.incidencias', 'i.fecha_desde', 'f.nombre as origen'])
            ->selectRaw("o.datos->>'CM' AS cm")->paginate(50);
        $filas->getCollection()->transform(function ($r) {
            $r->incidencias = json_decode($r->incidencias, true);

            return $r;
        });

        return response()->json($filas)->header('Cache-Control', 'no-store');
    }
}
