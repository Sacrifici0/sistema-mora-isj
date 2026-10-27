<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SincronizacionIndexRequest;
use App\Http\Resources\SincronizacionResource;
use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\ErrorInstitucional;
use App\Jobs\EjecutarSincronizacion;
use App\Models\Fuente;
use App\Models\Sincronizacion;
use App\Services\Auditoria\Auditor;
use App\Services\Sincronizacion\ConsultaSincronizacionService;
use App\Services\Sincronizacion\EjecutorSincronizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class SincronizacionController extends Controller
{
    public function __construct(
        private readonly ClienteInstitucional $cliente,
        private readonly Auditor $auditor,
        private readonly ConsultaSincronizacionService $consulta,
    ) {}

    public function estado(): JsonResponse
    {
        return response()->json($this->consulta->estado());
    }

    public function index(SincronizacionIndexRequest $request): AnonymousResourceCollection
    {
        return SincronizacionResource::collection($this->consulta->listar($request->validated()));
    }

    public function show(Sincronizacion $sincronizacion): JsonResponse
    {
        $sincronizacion->load(['fuente:id,nombre', 'usuario:id,name']);

        return response()->json([
            'data' => new SincronizacionResource($sincronizacion),
            'errores' => $this->consulta->errores($sincronizacion),
        ]);
    }

    public function ejecutar(EjecutorSincronizacion $ejecutor): JsonResponse
    {
        if ($ejecutor->importadores() === []) {
            return response()->json(['message' => 'No hay importadores configurados todavía.'], 422);
        }

        if ($ejecutor->enCurso()) {
            return response()->json(['message' => 'Ya hay una sincronización en curso.'], 409);
        }

        $ejecucionId = (string) Str::uuid();
        EjecutarSincronizacion::dispatch($ejecucionId, Sincronizacion::MANUAL, auth()->id());

        $this->auditor->registrar(
            Auditor::SINCRONIZAR,
            'sincronizacion',
            null,
            null,
            ['ejecucion_id' => $ejecucionId],
            Auditor::EXITOSA,
            'solicitar',
        );

        return response()->json([
            'message' => 'La sincronización comenzó.',
            'ejecucion_id' => $ejecucionId,
        ], 202);
    }

    public function probar(): JsonResponse
    {
        $inicio = now();
        try {
            $resultado = $this->cliente->probar();
            $fila = $this->registrar([
                'estado' => Sincronizacion::OK,
                'endpoint' => $resultado['endpoint'],
                'cantidad_registros' => $resultado['registros'],
                'cantidad_errores' => 0,
                'detalle_error' => null,
            ], $inicio);

            return response()->json([
                'message' => 'Conexión correcta.',
                'sincronizacion' => new SincronizacionResource($fila),
            ], 200);
        } catch (Throwable $e) {
            $error = ErrorInstitucional::describir($e);
            if ($error['status'] === 500) {
                report($e);
            }

            $fila = $this->registrar([
                'estado' => Sincronizacion::ERROR,
                'endpoint' => 'facturas/canceladas',
                'cantidad_errores' => 1,
                'detalle_error' => $error['detalle'],
            ], $inicio);

            return response()->json([
                'message' => $error['mensaje'],
                'sincronizacion' => new SincronizacionResource($fila),
            ], $error['status']);
        }
    }

    private function registrar(array $atributos, Carbon $inicio): Sincronizacion
    {
        $fuenteId = Fuente::where('nombre', 'GeoPagos')->value('id');

        $sincronizacion = Sincronizacion::create(array_merge($atributos, [
            'fuente_id' => $fuenteId,
            'tipo' => Sincronizacion::PRUEBA,
            'disparo' => Sincronizacion::MANUAL,
            'user_id' => auth()->id(),
            'fecha_inicio' => $inicio,
            'fecha_fin' => now(),
        ]))->load(['fuente:id,nombre', 'usuario:id,name']);

        $this->auditor->registrar(
            Auditor::SINCRONIZAR,
            'sincronizacion',
            $sincronizacion->id,
            null,
            ['endpoint' => $sincronizacion->endpoint, 'estado' => $sincronizacion->estado, 'detalle_error' => $sincronizacion->detalle_error],
            $sincronizacion->estado === Sincronizacion::OK ? Auditor::EXITOSA : Auditor::FALLIDA,
            'probar',
        );

        return $sincronizacion;
    }
}
