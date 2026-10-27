<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportacionPendientesController extends Controller
{
    public function index(Request $request, EjecucionesSincronizacion $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()), 403);

        return response()->json([
            'historial' => $ejecuciones->historial(),
            // Clave pública de la aplicación Reverb; nunca su secreto.
            'websocket_key' => config('broadcasting.connections.reverb.key'),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, EjecucionesSincronizacion $ejecuciones): JsonResponse
    {
        abort_unless(EjecucionesSincronizacion::puedeVer($request->user()) && $request->user()->tienePermiso('sincronizar'), 403);
        $resultado = $ejecuciones->iniciar($request->user());

        return response()->json([
            'message' => $resultado['nueva'] ? 'Importación parcial encolada.' : 'Ya hay una importación en curso.',
            'ejecucion' => $resultado['ejecucion'],
        ], $resultado['nueva'] ? 202 : 409)->header('Cache-Control', 'no-store');
    }
}
