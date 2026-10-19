<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContribuyenteIndexRequest;
use App\Http\Resources\ContribuyenteResource;
use App\Services\Contribuyentes\ContribuyenteService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Models\Contribuyente;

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

    public function show(Contribuyente $contribuyente): ContribuyenteResource
    {
        return new ContribuyenteResource(
            $this->contribuyentes->obtener($contribuyente)
        );
    }
}
