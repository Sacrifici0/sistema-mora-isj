<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deuda;
use App\Services\Acciones\AccionesDisponiblesService;
use Illuminate\Http\JsonResponse;

class AccionesDisponiblesController extends Controller
{
    public function __invoke(Deuda $deuda, AccionesDisponiblesService $acciones): JsonResponse
    {
        return response()->json($acciones->para($deuda));
    }
}
