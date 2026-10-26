<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConsultaInstitucionalRequest;
use App\Integrations\Institucional\ClienteInstitucional;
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

    public function configuracion(Request $request): JsonResponse
    {
        abort_unless($request->user()->estado === 'activo'
            && $request->user()->roles()->where('nombre', 'ADMINISTRADOR')->exists(), 403);

        return response()->json([
            'consultas_por_minuto' => config('services.institucional.consultas_por_minuto'),
        ])->header('Cache-Control', 'no-store');
    }
}
