<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarteraController;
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
    Route::get('/cartera/resumen', [CarteraController::class, 'resumen']);
    Route::get('/cartera/{deuda}', [CarteraController::class, 'show']);
    Route::get('/cartera', [CarteraController::class, 'index']);
});
