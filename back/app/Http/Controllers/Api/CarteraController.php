<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CarteraIndexRequest;
use App\Http\Resources\CarteraResource;
use App\Models\Deuda;
use App\Services\Cartera\CarteraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CarteraController extends Controller
{
    public function __construct(private readonly CarteraService $cartera)
    {
    }

    public function index(CarteraIndexRequest $request): AnonymousResourceCollection
    {
        return CarteraResource::collection($this->cartera->listar($request->validated()));
    }

    public function resumen(CarteraIndexRequest $request): JsonResponse
    {
        return response()->json($this->cartera->resumen($request->validated()));
    }

    public function show(Deuda $deuda): JsonResponse
    {
        return response()->json($this->cartera->ficha($deuda));
    }

    public function confirmarPago(Request $request, Deuda $deuda, int $revision): Response
    {
        $this->cartera->confirmarPago($deuda->id, $revision, $request->user()->id);

        return response()->noContent();
    }
}
