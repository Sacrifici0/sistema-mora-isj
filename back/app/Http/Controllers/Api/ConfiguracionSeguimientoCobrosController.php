<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfiguracionSeguimientoCobrosRequest;
use App\Models\ConfiguracionSeguimientoCobros;
use App\Services\Gestiones\ConfiguracionSeguimientoCobrosService;
use Illuminate\Http\JsonResponse;

class ConfiguracionSeguimientoCobrosController extends Controller
{
    public function __construct(
        private readonly ConfiguracionSeguimientoCobrosService $servicio
    ) {}

    public function index(): JsonResponse
    {
        return $this->respuesta(
            $this->servicio->obtener()
        );
    }

    public function update(
        ConfiguracionSeguimientoCobrosRequest $request
    ): JsonResponse {
        return $this->respuesta(
            $this->servicio->actualizar(
                $request->validated()
            )
        );
    }

    private function respuesta(
        ConfiguracionSeguimientoCobros $configuracion
    ): JsonResponse {
        return response()->json([
            'data' => [
                'cantidad' => $configuracion->cantidad,
                'unidad' => $configuracion->unidad,
                'version' => $configuracion->version,
                'actualizada_en' => $configuracion
                    ->updated_at?->toIso8601String(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}