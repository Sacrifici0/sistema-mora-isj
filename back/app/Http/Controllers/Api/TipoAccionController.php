<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SegmentosTipoAccionRequest;
use App\Http\Requests\TipoAccionRequest;
use App\Http\Resources\TipoAccionResource;
use App\Models\TipoAccion;
use App\Services\Acciones\TipoAccionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TipoAccionController extends Controller
{
    public function __construct(
        private readonly TipoAccionService $tipos
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        return TipoAccionResource::collection($this->tipos->listar());
    }

    public function catalogos(): JsonResponse
    {
        return response()->json($this->tipos->catalogos());
    }

    public function store(TipoAccionRequest $request): JsonResponse
    {
        return (new TipoAccionResource($this->tipos->crear($request->validated())))->response()->setStatusCode(201);
    }

    public function update(
        TipoAccionRequest $request,
        TipoAccion $tipoAccion
    ): TipoAccionResource {
        return new TipoAccionResource($this->tipos->actualizar($tipoAccion, $request->validated()));
    }

    public function destroy(TipoAccion $tipoAccion): Response
    {
        $this->tipos->darDeBaja($tipoAccion);

        return response()->noContent();
    }

    public function segmentos(
        SegmentosTipoAccionRequest $request,
        TipoAccion $tipoAccion
    ): TipoAccionResource {
        return new TipoAccionResource($this->tipos->sincronizarSegmentos($tipoAccion, $request->validated('configuraciones')));
    }
}
