<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MuestraRequest;
use App\Models\CorteMuestra;
use App\Models\Muestra;
use App\Models\Padron;
use App\Services\Auditoria\Auditor;
use App\Services\Seguimiento\GenerarCorte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Los integrantes quedan fijos: sin rutas para editarlos ni para borrar la muestra. */
class MuestraController extends Controller
{
    public function __construct(private readonly GenerarCorte $cortes, private readonly Auditor $auditor) {}

    public function index(): JsonResponse
    {
        $muestras = $this->consulta()->orderByRaw("estado = 'activa' DESC")->orderByDesc('id')->get();

        return response()->json(['data' => $muestras]);
    }

    public function show(int $muestra): JsonResponse
    {
        return response()->json(['data' => $this->consulta()->findOrFail($muestra)]);
    }

    public function previsualizar(Request $request): JsonResponse
    {
        $rango = $request->validate([
            'desde' => 'required|date_format:Y-m-d',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
        ]);

        return response()->json(['padrones' => $this->padronesDelRango($rango['desde'], $rango['hasta'])->count()]);
    }

    public function store(MuestraRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $this->exigirSinSincronizacion();
        $padrones = $datos['tipo'] === 'rango'
            ? $this->padronesDelRango($datos['desde'], $datos['hasta'])
            : Padron::whereIn('id', $datos['padron_ids'])->pluck('id');

        if ($datos['tipo'] === 'individual' && $padrones->count() !== count($datos['padron_ids'])) {
            throw ValidationException::withMessages(['padron_ids' => 'Alguno de los padrones seleccionados no existe.']);
        }
        if ($padrones->isEmpty()) {
            throw ValidationException::withMessages(['desde' => 'No hay padrones con deudas vencidas en ese rango de fechas.']);
        }

        $muestra = DB::transaction(function () use ($datos, $padrones, $request) {
            $muestra = Muestra::create([
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'periodicidad_meses' => $datos['periodicidad_meses'] ?? 1,
                'criterio' => $datos['tipo'] === 'rango'
                    ? ['tipo' => 'rango', 'campo' => 'fecha_primera_vencida', 'desde' => $datos['desde'], 'hasta' => $datos['hasta']]
                    : ['tipo' => 'individual'],
                'creada_por' => $request->user()->id,
            ]);
            foreach ($padrones->chunk(1000) as $bloque) {
                DB::table('muestra_padron')->insert(
                    $bloque->map(fn ($id) => ['muestra_id' => $muestra->id, 'padron_id' => $id])->values()->all()
                );
            }
            $this->auditor->registrar(Auditor::CREAR, 'muestras', $muestra->id, despues: [
                'criterio' => $muestra->criterio, 'padrones' => $padrones->count(),
            ]);
            // Línea base: sin este corte no habría con qué comparar hasta el primer cierre.
            $this->cortes->generar($muestra, CorteMuestra::MANUAL, $request->user()->id);

            return $muestra;
        });

        return response()->json(['data' => $this->consulta()->findOrFail($muestra->id)], 201);
    }

    public function estado(Request $request, Muestra $muestra): JsonResponse
    {
        $datos = $request->validate(['estado' => 'required|string|in:activa,archivada']);
        $anterior = $muestra->estado;
        $muestra->update($datos);
        $this->auditor->registrar(Auditor::ACTUALIZAR, 'muestras', $muestra->id, ['estado' => $anterior], $datos);

        return response()->json(['data' => $this->consulta()->findOrFail($muestra->id)]);
    }

    public function periodicidad(Request $request, Muestra $muestra): JsonResponse
    {
        $datos = $request->validate(['periodicidad_meses' => 'required|integer|in:1,4']);
        $anterior = $muestra->periodicidad_meses;
        $muestra->update($datos);
        $this->auditor->registrar(Auditor::ACTUALIZAR, 'muestras', $muestra->id, ['periodicidad_meses' => $anterior], $datos);

        return response()->json(['data' => $this->consulta()->findOrFail($muestra->id)]);
    }

    private function consulta()
    {
        return Muestra::query()
            ->with('creador:id,name')
            ->withCount(['padrones', 'cortes'])
            ->withMax('cortes as ultimo_corte', 'fecha_corte');
    }

    /** Incluye una sola vez al padrón; la deuda local sin fuente no cuenta si tiene otra fuente. */
    private function padronesDelRango(string $desde, string $hasta): Collection
    {
        return DB::table('deudas as d')
            ->join('padrones as p', 'p.id', '=', 'd.padron_id')
            ->whereRaw('d.fuente_id IS NOT DISTINCT FROM p.fuente_id')
            ->whereBetween('d.fecha_primera_vencida', [$desde, $hasta])
            ->distinct()->orderBy('p.id')->pluck('p.id');
    }

    private function exigirSinSincronizacion(): void
    {
        if ($this->cortes->sincronizacionEnCurso()) {
            throw ValidationException::withMessages(['sincronizacion' => 'Hay una sincronización en curso. Esperá a que termine para generar el corte.']);
        }
    }
}
