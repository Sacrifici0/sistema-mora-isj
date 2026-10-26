<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PruebaApiInstitucionalRequest;
use App\Http\Requests\ConsultaInstitucionalRequest;
use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\EndpointsInstitucionales;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PruebasApiInstitucionalController extends Controller
{
    public function consultar(ConsultaInstitucionalRequest $request, ClienteInstitucional $cliente): JsonResponse
    {
        $origen = $request->route('origen');
        try {
            return response()->json([
                ...$cliente->paginaConsulta($origen, $request->route('consulta'), $request->validated()),
                'fecha' => now()->toIso8601String(),
                'origen' => $origen,
                'consulta' => $request->route('consulta'),
            ])->header('Cache-Control', 'no-store');
        } catch (RequestException $e) {
            $mensaje = 'El servicio institucional respondió con error (HTTP '.$e->response->status().').';
            $status = 502;
        } catch (ConnectionException) {
            $mensaje = 'No se pudo conectar con el servicio o se agotó el tiempo de espera.';
            $status = 504;
        } catch (\UnexpectedValueException) {
            $mensaje = 'El servicio institucional respondió con una página de formato inesperado.';
            $status = 502;
        } catch (RuntimeException) {
            $mensaje = 'No se pudo preparar la conexión. Revisá la configuración institucional del backend.';
            $status = 503;
        }

        return response()->json(['message' => $mensaje], $status)->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->estado === 'activo'
            && $request->user()->roles()->where('nombre', 'ADMINISTRADOR')->exists(), 403);

        $endpoints = [];
        foreach (EndpointsInstitucionales::CATALOGO as $ruta => $datos) {
            $endpoints[] = ['endpoint' => $ruta, ...$datos];
        }

        return response()->json(['endpoints' => $endpoints]);
    }

    public function probar(PruebaApiInstitucionalRequest $request, ClienteInstitucional $cliente): JsonResponse
    {
        $datos = $request->validated();
        $parametros = array_intersect_key($datos, array_flip(['fecha_desde', 'fecha_hasta']));
        $inicio = hrtime(true);
        $resultado = ['estado' => 'error', 'status_http' => null, 'cantidad_registros' => null];

        try {
            $resumen = $cliente->diagnosticar($datos['endpoint'], $parametros);
            $resultado = array_merge($resultado, $resumen, [
                'estado' => $resumen['formato_valido'] ? 'ok' : 'error',
                'message' => $resumen['formato_valido']
                    ? 'Consulta completada correctamente.'
                    : 'El servicio respondió con un formato inesperado o una redirección.',
            ]);
        } catch (RequestException $e) {
            $resultado['status_http'] = $e->response->status();
            $resultado['message'] = match ($e->response->status()) {
                401 => 'El servicio rechazó las credenciales institucionales (HTTP 401).',
                422 => 'El servicio rechazó los parámetros enviados (HTTP 422).',
                503 => 'El servicio institucional no está disponible (HTTP 503).',
                default => 'El servicio institucional respondió con error (HTTP '.$e->response->status().').',
            };
        } catch (ConnectionException $e) {
            $resultado['message'] = 'No se pudo conectar con el servicio o se agotó el tiempo de espera.';
        } catch (RuntimeException $e) {
            $resultado['message'] = 'No se pudo preparar la conexión. Revisá la configuración institucional del backend.';
        }

        // HTTP 200 indica que se completó el diagnóstico; estado/status_http describen la API externa.
        return response()->json([
            ...$resultado,
            'endpoint' => $datos['endpoint'],
            'parametros' => (object) $parametros,
            'duracion_ms' => round((hrtime(true) - $inicio) / 1_000_000, 2),
            'fecha' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }
}
