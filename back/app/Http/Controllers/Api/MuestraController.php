<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MuestraRequest;
use App\Models\Muestra;
use App\Models\Padron;
use App\Services\Auditoria\Auditor;
use App\Services\Seguimiento\GenerarCorte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Jobs\GenerarMuestraSeguimiento;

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
        $request->validate([
            'desde' => 'missing',
            'hasta' => 'missing',
        ]);

        $this->exigirSinSincronizacion();

        $resumen = $this->cortes->carteraPendiente()
            ->selectRaw('
                COUNT(DISTINCT p.id) AS padrones,
                SUM(d.importe_vencido) AS importe_vencido
            ')
            ->first();

        return response()->json([
            'padrones' => (int) $resumen->padrones,
            'importe_vencido' => $resumen->importe_vencido,
        ])->header('Cache-Control', 'no-store');
    }

    public function store(MuestraRequest $request): JsonResponse
{
    $datos = $request->validated();

    $this->cortes->exigirSinSincronizacion();

    if ($datos['tipo'] === 'individual') {
        $cantidad = Padron::whereIn(
            'id',
            $datos['padron_ids']
        )->count();

        if ($cantidad !== count($datos['padron_ids'])) {
            throw ValidationException::withMessages([
                'padron_ids' =>
                    'Alguno de los padrones seleccionados no existe.',
            ]);
        }
    }

    if (
        $datos['tipo'] === 'cartera'
        && ! $this->cortes->carteraPendiente()->exists()
    ) {
        throw ValidationException::withMessages([
            'cartera' =>
                'No hay padrones pendientes para integrar la muestra.',
        ]);
    }

    $muestra = DB::transaction(function () use ($datos, $request) {

        $criterio = [
            'tipo' => $datos['tipo'],
        ];

        if ($datos['tipo'] === 'individual') {
            $criterio['padron_ids'] = $datos['padron_ids'];
        }

        $muestra = Muestra::create([
            'nombre' => $datos['nombre'],

            'descripcion' => $datos['descripcion'] ?? null,

            'periodicidad_meses' =>
                $datos['periodicidad_meses'] ?? 1,

            'criterio' => $criterio,

            'creada_por' => $request->user()->id,

            'estado_generacion' =>
                Muestra::GENERACION_PENDIENTE,
        ]);

        $this->auditor->registrar(
            Auditor::CREAR,
            'muestras',
            $muestra->id,
            despues: [
                'tipo' => $datos['tipo'],
                'estado_generacion' =>
                    Muestra::GENERACION_PENDIENTE,
            ]
        );

        GenerarMuestraSeguimiento::dispatch($muestra->id)
            ->onConnection('seguimiento')
            ->onQueue('seguimiento')
            ->beforeCommit();

        return $muestra;
    });

    return response()->json([
        'data' => $this->consulta()->findOrFail($muestra->id),
    ], 202);
}
public function estado(
    Request $request,
    Muestra $muestra
): JsonResponse {
    $datos = $request->validate([
        'estado' => 'required|string|in:activa,archivada',
    ]);

    DB::transaction(function () use ($muestra, $datos) {

        $actual = Muestra::query()
            ->lockForUpdate()
            ->findOrFail($muestra->id);

        $this->exigirMuestraConfigurable($actual);

        $anterior = $actual->estado;

        $actual->update($datos);

        $this->auditor->registrar(
            Auditor::ACTUALIZAR,
            'muestras',
            $actual->id,
            ['estado' => $anterior],
            $datos
        );
    });

    return response()->json([
        'data' => $this->consulta()
            ->findOrFail($muestra->id),
    ]);
}
    public function periodicidad(
    Request $request,
    Muestra $muestra
): JsonResponse {
    $datos = $request->validate([
        'periodicidad_meses' => 'required|integer|in:1,4',
    ]);

    DB::transaction(function () use ($muestra, $datos) {

        $actual = Muestra::query()
            ->lockForUpdate()
            ->findOrFail($muestra->id);

        $this->exigirMuestraConfigurable($actual);

        $anterior = $actual->periodicidad_meses;

        $actual->update($datos);

        $this->auditor->registrar(
            Auditor::ACTUALIZAR,
            'muestras',
            $actual->id,
            ['periodicidad_meses' => $anterior],
            $datos
        );
    });

    return response()->json([
        'data' => $this->consulta()
            ->findOrFail($muestra->id),
    ]);
}

private function exigirMuestraConfigurable(
    Muestra $muestra
): void {
    if (! $muestra->generacionCompletada()) {
        throw ValidationException::withMessages([
            'muestra' =>
                'La muestra todavía no está disponible para modificar su configuración.',
        ]);
    }

    if ($muestra->generacionCorteEnCurso()) {
        throw ValidationException::withMessages([
            'muestra' =>
                'Esperá a que termine la generación del corte para modificar la muestra.',
        ]);
    }
}

    private function consulta()
    {
        return Muestra::query()
            ->with('creador:id,name')
            ->withCount(['padrones', 'cortes'])
            ->withMax('cortes as ultimo_corte', 'fecha_corte');
    }



    private function exigirSinSincronizacion(): void
    {
        if ($this->cortes->sincronizacionEnCurso()) {
            throw ValidationException::withMessages(['sincronizacion' => 'Hay una sincronización en curso. Esperá a que termine para generar el corte.']);
        }
    }
}
