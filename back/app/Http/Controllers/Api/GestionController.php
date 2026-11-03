<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GestionesIndexRequest;
use App\Http\Resources\GestionDetalleResource;
use App\Http\Resources\GestionResource;
use App\Models\Accion;
use App\Services\Gestiones\HistorialGestionesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Http\Requests\RegistrarGestionRequest;
use App\Services\Gestiones\RegistrarGestionService;

/** GM-35: historial de gestiones. Solo lectura; ejecutar una gestión es la GM-29. */
class GestionController extends Controller
{
    public function __construct(private readonly HistorialGestionesService $historial) {}

    public function index(GestionesIndexRequest $request): AnonymousResourceCollection
    {
        return GestionResource::collection($this->historial->listar($request->validated()));
    }

    public function filtros(): JsonResponse
    {
        return response()->json($this->historial->filtros());
    }

    public function show(Accion $accion): GestionDetalleResource
    {
        return new GestionDetalleResource($this->historial->detalle($accion));
    }

    public function store(
        RegistrarGestionRequest $request,
        RegistrarGestionService $registrador
    ): GestionDetalleResource {
        $gestion = $registrador->registrar(
            $request->validated(),
            $request->user()->id
        );

        return new GestionDetalleResource(
            $this->historial->detalle($gestion)
        );
    }
}
