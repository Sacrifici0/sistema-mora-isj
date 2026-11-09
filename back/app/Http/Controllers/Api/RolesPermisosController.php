<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RolesPermisosRequest;
use App\Services\Seguridad\RolesPermisosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RolesPermisosController extends Controller
{
    public function __construct(private readonly RolesPermisosService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->servicio->obtener($request->user())]);
    }

    public function update(RolesPermisosRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->servicio->guardar($request->user(), $request->validated())]);
    }
}
