<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PadronIndexRequest;
use App\Http\Resources\PadronResource;
use App\Models\Padron;
use App\Services\Padrones\PadronService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PadronController extends Controller
{
    public function __construct(
        private readonly PadronService $padrones
    ) {
    }

    public function index(
        PadronIndexRequest $request
    ): AnonymousResourceCollection {
        return PadronResource::collection(
            $this->padrones->listar($request->validated())
        );
    }

    public function show(Padron $padron): PadronResource
    {
        return new PadronResource(
            $this->padrones->obtener($padron)
        );
    }
}
