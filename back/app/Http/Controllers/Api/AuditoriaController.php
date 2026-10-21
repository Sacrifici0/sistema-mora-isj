<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuditoriaIndexRequest;
use App\Http\Resources\AuditoriaResource;
use App\Models\Auditoria;
use App\Services\Auditoria\ConsultaAuditoriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** GM-35: bitácora de auditoría. Sin rutas de modificación (SEG-AUD-02). */
class AuditoriaController extends Controller
{
    public function __construct(private readonly ConsultaAuditoriaService $consulta) {}

    public function index(AuditoriaIndexRequest $request): AnonymousResourceCollection
    {
        return AuditoriaResource::collection($this->consulta->listar($request->validated()));
    }

    public function filtros(): JsonResponse
    {
        return response()->json($this->consulta->filtros());
    }

    public function show(int $auditoria): AuditoriaResource
    {
        // La PK es (id, fecha_hora) por el particionado; el id sigue siendo único.
        return (new AuditoriaResource(Auditoria::with('usuario:id,name')->findOrFail($auditoria)))->conDetalle();
    }
}
