<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Integrations\Institucional\ClienteInstitucional;
use App\Models\Fuente;
use App\Models\Sincronizacion;
use App\Services\Auditoria\Auditor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use RuntimeException;

class SincronizacionController extends Controller
{
    public function __construct(
        private readonly ClienteInstitucional $cliente,
        private readonly Auditor $auditor,
    ) {}

    public function estado(): JsonResponse
    {
        $ultimaExitosa = $this->fila(Sincronizacion::with('fuente:id,nombre')->where('estado', 'ok')->orderByDesc('fecha_inicio')->first());
        $historial = Sincronizacion::with('fuente:id,nombre')->orderByDesc('fecha_inicio')->limit(20)->get()->map(fn ($s) => $this->fila($s))->toArray();

        return response()->json([
            'ultima_exitosa' => $ultimaExitosa,
            'historial' => $historial,
        ]);
    }

    public function probar(): JsonResponse
    {
        $inicio = now();
        try {
            $resultado = $this->cliente->probar();
            $fila = $this->registrar([
                'estado' => 'ok',
                'endpoint' => $resultado['endpoint'],
                'cantidad_registros' => $resultado['registros'],
                'cantidad_errores' => 0,
                'detalle_error' => null,
            ], $inicio);

            return response()->json([
                'message' => 'Conexión correcta.',
                'sincronizacion' => $this->fila($fila),
            ], 200);
        } catch (RequestException $e) {
            $fila = $this->registrar([
                'estado' => 'error',
                'endpoint' => 'facturas/canceladas',
                'cantidad_errores' => 1,
                'detalle_error' => 'HTTP '.$e->response->status(),
            ], $inicio);

            return response()->json([
                'message' => 'La API institucional respondió con error.',
                'sincronizacion' => $this->fila($fila),
            ], 502);
        } catch (ConnectionException) {
            // Timeout o DNS: no extiende RequestException ni RuntimeException.
            $fila = $this->registrar([
                'estado' => 'error',
                'endpoint' => 'facturas/canceladas',
                'cantidad_errores' => 1,
                'detalle_error' => 'Sin conexión con la API institucional',
            ], $inicio);

            return response()->json([
                'message' => 'No se pudo conectar con la API institucional.',
                'sincronizacion' => $this->fila($fila),
            ], 504);
        } catch (RuntimeException $e) {
            $fila = $this->registrar([
                'estado' => 'error',
                'cantidad_errores' => 1,
                'detalle_error' => $e->getMessage(),
            ], $inicio);

            return response()->json([
                'message' => $e->getMessage(),
                'sincronizacion' => $this->fila($fila),
            ], 503);
        }
    }

    private function fila(?Sincronizacion $s): ?array
    {
        if (! $s) {
            return null;
        }

        return [
            'id' => $s->id,
            'origen' => $s->fuente?->nombre,
            'endpoint' => $s->endpoint,
            'estado' => $s->estado,
            'fecha_inicio' => $s->fecha_inicio,
            'fecha_fin' => $s->fecha_fin,
            'cantidad_registros' => $s->cantidad_registros,
            'cantidad_errores' => $s->cantidad_errores,
            'detalle_error' => $s->detalle_error,
        ];
    }

    private function registrar(array $atributos, Carbon $inicio): Sincronizacion
    {
        $fuenteId = Fuente::where('nombre', 'GeoPagos')->value('id');

        $sincronizacion = Sincronizacion::create(array_merge($atributos, [
            'fuente_id' => $fuenteId,
            'fecha_inicio' => $inicio,
            'fecha_fin' => now(),
        ]));

        $this->auditor->registrar(
            Auditor::SINCRONIZAR,
            'sincronizacion',
            $sincronizacion->id,
            null,
            ['endpoint' => $sincronizacion->endpoint, 'estado' => $sincronizacion->estado, 'detalle_error' => $sincronizacion->detalle_error],
            $sincronizacion->estado === 'ok' ? Auditor::EXITOSA : Auditor::FALLIDA,
            'probar',
        );

        return $sincronizacion;
    }
}
