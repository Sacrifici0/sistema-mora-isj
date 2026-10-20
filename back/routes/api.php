<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarteraController;
use App\Http\Controllers\Api\SincronizacionController;
use App\Http\Controllers\Api\PruebasApiInstitucionalController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ContribuyenteController;
use App\Http\Controllers\Api\PadronController;
use App\Http\Controllers\Api\TipoAccionController;
use App\Http\Controllers\Api\AccionesDisponiblesController;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();
        $db = 'ok';
    } catch (\Throwable $e) {
        $db = 'error: '.$e->getMessage();
    }

    return response()->json(['status' => 'ok', 'db' => $db]);
});

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // /cartera/resumen antes de /cartera/{deuda}, si no la ruta con parametro la captura.
    Route::middleware('can:ver_cartera')->group(function () {
        Route::get('/cartera/resumen', [CarteraController::class, 'resumen']);
        Route::get('/cartera/{deuda}', [CarteraController::class, 'show']);
        Route::get('/cartera', [CarteraController::class, 'index']);
        Route::get('/contribuyentes', [ContribuyenteController::class, 'index']);
        Route::get('/contribuyentes/{contribuyente}', [ContribuyenteController::class, 'show']);
        Route::get('/padrones', [PadronController::class, 'index']);
        Route::get('/padrones/{padron}', [PadronController::class, 'show']);
        Route::get('/deudas/{deuda}/acciones-disponibles', AccionesDisponiblesController::class);
    });

    // /tipos-accion/catalogos antes de /tipos-accion/{tipoAccion}, igual que /cartera/resumen.
    Route::middleware('can:administrar_tipos_accion')->group(function () {
        Route::get('/tipos-accion/catalogos', [TipoAccionController::class, 'catalogos']);
        Route::get('/tipos-accion', [TipoAccionController::class, 'index']);
        Route::post('/tipos-accion', [TipoAccionController::class, 'store']);
        Route::put('/tipos-accion/{tipoAccion}', [TipoAccionController::class, 'update']);
        Route::delete('/tipos-accion/{tipoAccion}', [TipoAccionController::class, 'destroy']);
        Route::put('/tipos-accion/{tipoAccion}/segmentos', [TipoAccionController::class, 'segmentos']);
    });

    Route::get('/sincronizacion/estado', [SincronizacionController::class, 'estado'])
        ->middleware('can:ver_sincronizacion');
    Route::post('/sincronizacion/probar', [SincronizacionController::class, 'probar'])
        ->middleware('can:sincronizar');

    Route::middleware('can:sincronizar')->group(function () {
        Route::get('/pruebas-api/endpoints', [PruebasApiInstitucionalController::class, 'index']);
        Route::post('/pruebas-api/probar', [PruebasApiInstitucionalController::class, 'probar'])
            ->middleware('throttle:6,1');
    });
});
