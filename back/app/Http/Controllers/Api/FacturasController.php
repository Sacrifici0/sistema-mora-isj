<?php

namespace App\Http\Controllers\Api;

use App\Integrations\Institucional\ClienteInstitucional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Illuminate\Http\Client\HttpClientException;
use App\Models\Fuente;
use Illuminate\Validation\Rule;

class FacturasController
{
    public function __invoke(Request $request, ClienteInstitucional $cliente): JsonResponse
    {
        abort_unless($request->user()->estado === 'activo', 403);
        $filtros = $request->validate([
            'origen' => ['required', Rule::in(Fuente::INSTITUCIONALES)],
            'cm' => 'required|integer',
            'estado' => ['sometimes', 'required', 'string', 'regex:/\A(?:PENDIENTE|CANCELADA|[A-Z0-9])\z/i'],
            'vencida' => 'sometimes|required|in:true,false,0,1',
            'incluir_convenios' => 'sometimes|required|in:true,false,0,1',
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'cm.integer' => 'El CM debe ser un número entero.',
            'estado.string' => 'El estado debe ser un texto.',
            'estado.regex' => 'Indicá PENDIENTE, CANCELADA o un código alfanumérico de un carácter.',
            'origen.in' => 'El origen debe ser Geo Tributo o SUCIVE.',
            'in' => 'El filtro :attribute debe ser true, false, 1 o 0.',
        ]);

        try {
            $origen = $filtros['origen'];
            unset($filtros['origen']);
            $facturas = $cliente->facturas($filtros, $origen);
        } catch (HttpClientException|RuntimeException $e) {
            return response()->json(['message' => 'No se pudieron consultar las facturas en la Intendencia.'], 502);
        }

        return response()->json($facturas)->header('Cache-Control', 'no-store');
    }
}
