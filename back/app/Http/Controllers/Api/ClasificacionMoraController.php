<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClasificacionMoraRequest;
use App\Http\Requests\ConfiguracionGeneralMoraRequest;
use App\Http\Resources\ClasificacionMoraResource;
use App\Models\ClaseDeudor;
use App\Models\ConfiguracionMora;
use App\Services\Mora\ClasificacionMoraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ClasificacionMoraController extends Controller
{
    public function __construct(private readonly ClasificacionMoraService $servicio) {}

    public function index(): AnonymousResourceCollection
    {
        return ClasificacionMoraResource::collection(
            ClaseDeudor::with('configuracionMora')->orderBy('nombre')->orderBy('id')->paginate(25)
        );
    }

    public function show(ClaseDeudor $clasificacion): ClasificacionMoraResource
    {
        return new ClasificacionMoraResource($clasificacion->load('configuracionMora'));
    }

    public function store(ClasificacionMoraRequest $request): JsonResponse
    {
        return (new ClasificacionMoraResource($this->servicio->guardar(null, $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function update(ClasificacionMoraRequest $request, ClaseDeudor $clasificacion): ClasificacionMoraResource
    {
        return new ClasificacionMoraResource($this->servicio->guardar($clasificacion, $request->validated()));
    }

    public function general(): JsonResponse
    {
        return $this->respuestaGeneral($this->servicio->general());
    }

    public function actualizarGeneral(ConfiguracionGeneralMoraRequest $request): JsonResponse
    {
        return $this->respuestaGeneral($this->servicio->actualizarGeneral($request->validated()));
    }

    private function respuestaGeneral(ConfiguracionMora $perfil): JsonResponse
    {
        return response()->json(['data' => [
            'version' => (int) $perfil->version,
            'temprana_hasta' => $perfil->temprana_hasta,
            'inicial_hasta' => $perfil->inicial_hasta,
            'rangos' => $perfil->rangos(),
        ]]);
    }
}
