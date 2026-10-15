<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarteraController;
use App\Http\Controllers\Api\SincronizacionController;
use App\Http\Controllers\Api\PruebasApiInstitucionalController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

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
