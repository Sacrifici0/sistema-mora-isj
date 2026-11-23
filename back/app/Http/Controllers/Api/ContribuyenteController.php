<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContribuyenteIndexRequest;
use App\Http\Resources\ContribuyenteResource;
use App\Services\Contribuyentes\ContribuyenteService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Models\Contribuyente;
use App\Integrations\Institucional\ClienteInstitucional;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;

class ContribuyenteController extends Controller
{
    public function __construct(
        private readonly ContribuyenteService $contribuyentes
    ) {
    }

    public function index(
        ContribuyenteIndexRequest $request
    ): AnonymousResourceCollection {
        return ContribuyenteResource::collection(
            $this->contribuyentes->listar($request->validated())
        );
    }

    public function pendientes(Contribuyente $contribuyente, string $tipo, ClienteInstitucional $cliente): JsonResponse
    {
        $documento = trim((string) $contribuyente->documento);
        abort_if($documento === '', 422, 'El contribuyente no tiene documento asociado.');
        try {
            $filas = $cliente->pendientesPorDocumento($tipo, $documento);
        } catch (HttpClientException|\RuntimeException $e) {
            return response()->json(['message' => 'No se pudo consultar el listado en la Intendencia.'], 502);
        }
        return response()->json(['data' => $filas])->header('Cache-Control', 'no-store');
    }

    public function show(Contribuyente $contribuyente): ContribuyenteResource
    {
        return new ContribuyenteResource(
            $this->contribuyentes->obtener($contribuyente)
        );
    }
}
