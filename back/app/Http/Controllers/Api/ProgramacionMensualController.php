<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Sincronizacion\ProgramacionMensual;
use Illuminate\Http\Request;

class ProgramacionMensualController extends Controller
{
    public function index(Request $request, ProgramacionMensual $programacion)
    {
        $programacion->autorizar($request->user());

        return response()->json(['data' => $programacion->estado()])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, ProgramacionMensual $programacion)
    {
        $programacion->autorizar($request->user());
        $datos = $request->validate([
            'activa' => 'required|boolean', 'dia' => 'required|integer|between:1,31',
            'hora' => ['required', 'string', 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/D'],
            'version' => 'required|integer|min:1',
        ], ['hora.regex' => 'La hora debe tener el formato HH:mm, entre 00:00 y 23:59.'], ['dia' => 'día del mes', 'hora' => 'hora de ejecución']);

        return response()->json(['data' => $programacion->guardar($request->user(), $datos)])->header('Cache-Control', 'no-store');
    }
}
