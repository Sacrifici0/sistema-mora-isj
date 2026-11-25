<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Accion;
use App\Services\Gestiones\ConsultaCobrosGestionService;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConsultaCobrosGestionController
{
    public function __invoke(
        Request $request,
        Accion $accion,
        ConsultaCobrosGestionService $servicio
    ): JsonResponse {
        abort_unless(
            $request->user()->estado === 'activo',
            403
        );

        try {
            $resultado = $servicio->consultar($accion);

            return response()
                ->json($resultado)
                ->header('Cache-Control', 'no-store');

        } catch (
            HttpClientException |
            \RuntimeException |
            \InvalidArgumentException $e
        ) {
            report($e);

            return response()->json([
                'message' => 'No se pudieron consultar los cobros en la Intendencia.',
            ], 502);
        }
    }
}