<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContribuyenteIndexRequest;
use App\Http\Resources\ContribuyenteResource;
use App\Services\Contribuyentes\ContribuyenteService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Integrations\Institucional\ClienteInstitucional;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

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
        $inicio = hrtime(true);
        $paginas = [];
        $origenes = Deuda::query()->whereIn('deudas.padron_id', $contribuyente->padrones()->select('id'))
            ->leftJoin('fuentes', 'fuentes.id', '=', 'deudas.fuente_id')->distinct()->pluck('fuentes.nombre');
        $admitidos = $origenes->intersect(Fuente::INSTITUCIONALES);
        $sinOrigen = $origenes->isEmpty() || $origenes->count() !== $admitidos->count();
        $filas = [];
        try {
            foreach ($admitidos as $origen) {
                $medir = function (int $pagina, float $duracion) use (&$paginas, $origen) {
                    $paginas[] = ['origen' => $origen, 'pagina' => $pagina, 'duracion_ms' => $duracion];
                };
                array_push($filas, ...$cliente->pendientesPorDocumento($tipo, $documento, $origen, $medir));
            }
        } catch (HttpClientException|\RuntimeException $e) {
            return response()->json(['message' => 'No se pudo consultar el listado en la Intendencia.'], 502);
        } finally {
            Log::info('Consulta institucional de pendientes', [
                'tipo' => $tipo,
                'duracion_ms' => round((hrtime(true) - $inicio) / 1e6, 1),
                'paginas_consultadas' => count($paginas),
                'paginas' => $paginas,
            ]);
        }
        return response()->json(['data' => $filas, 'origenes' => $admitidos->values(), 'sin_origen' => $sinOrigen])->header('Cache-Control', 'no-store');
    }

    public function show(Contribuyente $contribuyente): ContribuyenteResource
    {
        return new ContribuyenteResource(
            $this->contribuyentes->obtener($contribuyente)
        );
    }
}
