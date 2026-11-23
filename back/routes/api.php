<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarteraController;
use App\Http\Controllers\Api\CorteMuestraController;
use App\Http\Controllers\Api\MuestraController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ContribuyenteController;
use App\Http\Controllers\Api\PadronController;
use App\Http\Controllers\Api\TipoAccionController;
use App\Http\Controllers\Api\AccionesDisponiblesController;
use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\GestionController;
use App\Http\Controllers\Api\SincronizacionController;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();
        $db = 'ok';
    } catch (\Throwable $e) {
        $db = 'error: '.$e->getMessage();
    }

    return response()->json(['status' => 'ok', 'db' => $db]);
});

// Límite por IP: cada intento escribe en la auditoría.
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', \App\Http\Middleware\VerificarCuenta::class])->group(function () {
    Route::middleware('can:administrar_roles_permisos')->prefix('configuracion/roles-permisos')->group(function () {
        $controller = \App\Http\Controllers\Api\RolesPermisosController::class;
        Route::get('/', [$controller, 'index']);
        Route::put('/', [$controller, 'update']);
    });
    Route::middleware('can:administrar_usuarios')->prefix('configuracion/usuarios')->group(function () {
        $controller = \App\Http\Controllers\Api\UsuarioController::class;
        Route::get('/', [$controller, 'index']);
        Route::get('/roles', [$controller, 'roles']);
        Route::post('/', [$controller, 'store']);
        Route::get('/{usuario}', [$controller, 'show'])->whereNumber('usuario');
        Route::put('/{usuario}', [$controller, 'update'])->whereNumber('usuario');
        Route::patch('/{usuario}/estado', [$controller, 'estado'])->whereNumber('usuario')->name('usuarios.estado');
        Route::put('/{usuario}/password', [$controller, 'password'])->whereNumber('usuario')->name('usuarios.password');
    });

    Route::middleware('can:administrar_clasificaciones_mora')->prefix('configuracion')->group(function () {
        $controller = \App\Http\Controllers\Api\ClasificacionMoraController::class;
        Route::get('/mora-general', [$controller, 'general']);
        Route::put('/mora-general', [$controller, 'actualizarGeneral']);
        Route::get('/clasificaciones-mora', [$controller, 'index']);
        Route::post('/clasificaciones-mora', [$controller, 'store']);
        Route::get('/clasificaciones-mora/{clasificacion}', [$controller, 'show'])->whereNumber('clasificacion');
        Route::put('/clasificaciones-mora/{clasificacion}', [$controller, 'update'])->whereNumber('clasificacion');
        Route::patch('/clasificaciones-mora/{clasificacion}/estado', [$controller, 'update'])->whereNumber('clasificacion');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('/me', [AuthController::class, 'me'])->name('auth.me');
    Route::put('/me/password', [AuthController::class, 'cambiarPassword'])->middleware('throttle:6,1')->name('auth.password');

    // /cartera/resumen antes de /cartera/{deuda}, si no la ruta con parametro la captura.
    Route::get('/{ambito}/{entidad}/contactos', [\App\Http\Controllers\Api\ContactoController::class, 'index'])
        ->whereIn('ambito', ['padrones', 'contribuyentes'])->whereNumber('entidad')->middleware('can:ver_cartera');
    Route::middleware(['can:ver_cartera', 'can:editar_contactos'])->group(function () {
        Route::post('/{ambito}/{entidad}/contactos', [\App\Http\Controllers\Api\ContactoController::class, 'store'])
            ->whereIn('ambito', ['padrones', 'contribuyentes'])->whereNumber('entidad');
        Route::put('/contactos/{contacto}', [\App\Http\Controllers\Api\ContactoController::class, 'update'])->whereNumber('contacto');
        Route::delete('/contactos/{contacto}', [\App\Http\Controllers\Api\ContactoController::class, 'destroy'])->whereNumber('contacto');
        Route::post('/contactos/{contacto}/reactivar', [\App\Http\Controllers\Api\ContactoController::class, 'reactivar'])->whereNumber('contacto');
    });
    Route::middleware('can:ver_cartera')->group(function () {
        Route::get('/contribuyentes/{contribuyente}/contactos/historial', [\App\Http\Controllers\Api\ContactoController::class, 'historial'])->whereNumber('contribuyente');
        Route::get('/facturas', \App\Http\Controllers\Api\FacturasController::class);
        Route::middleware('can:confirmar_pagos')->group(function () {
            $revision = \App\Http\Controllers\Api\RevisionPendienteController::class;
            Route::post('/revisiones-pendientes/{revision}/consultar-cobros', [$revision, 'consultar'])->whereNumber('revision')->middleware('throttle:6,1');
            Route::post('/revisiones-pendientes/{revision}/confirmar-pago', [$revision, 'confirmar'])->whereNumber('revision');
            Route::post('/confirmaciones-pago/{confirmacion}/revertir', [$revision, 'revertir'])->whereNumber('confirmacion');
        });
        Route::get('/cartera/resumen', [CarteraController::class, 'resumen']);
        Route::get('/cartera/{deuda}', [CarteraController::class, 'show']);
        Route::get('/cartera', [CarteraController::class, 'index']);
        Route::get('/contribuyentes', [ContribuyenteController::class, 'index']);
        Route::get('/contribuyentes/{contribuyente}', [ContribuyenteController::class, 'show']);
        Route::get('/contribuyentes/{contribuyente}/consulta-cobros', \App\Http\Controllers\Api\ConsultaCobrosPerfilController::class)
            ->whereNumber('contribuyente')->middleware('throttle:6,1');
        Route::get('/contribuyentes/{contribuyente}/pendientes/{tipo}', [ContribuyenteController::class, 'pendientes'])
            ->whereNumber('contribuyente')->whereIn('tipo', ['facturas', 'convenios']);
        Route::get('/padrones', [PadronController::class, 'index']);
        Route::get('/padrones/{padron}', [PadronController::class, 'show']);
        Route::get('/padrones/{padron}/cobros', \App\Http\Controllers\Api\CobrosPadronController::class)->whereNumber('padron');
        Route::get('/padrones/{padron}/historial-pendientes', \App\Http\Controllers\Api\HistorialPendientesController::class)->whereNumber('padron');
        Route::get('/deudas/{deuda}/acciones-disponibles', AccionesDisponiblesController::class);
        Route::get('/cobros', [\App\Http\Controllers\Api\CobroController::class, 'index']);
        Route::get('/cobros/{cobro}', [\App\Http\Controllers\Api\CobroController::class, 'show'])->whereNumber('cobro');
        Route::get('/gestiones/filtros', [GestionController::class, 'filtros']);
        Route::get('/gestiones', [GestionController::class, 'index']);
        Route::get('/gestiones/{accion}', [GestionController::class, 'show']);
    });

    Route::patch(
    '/gestiones/{accion}',
    [GestionController::class, 'update']
)->middleware('can:registrar_acciones');


Route::post(
    '/gestiones/{accion}/validar',
    [GestionController::class, 'validar']
)->middleware('can:validar_acciones');

Route::post(
    '/gestiones/{accion}/observar',
    [GestionController::class, 'observar']
)->middleware('can:validar_acciones');


    Route::get('/canales', function () {
    return \App\Models\Canal::query()
        ->where('activo', true)
        ->orderBy('nombre')
        ->get(['id', 'nombre']);
    })->middleware('can:registrar_acciones');
    Route::post('/gestiones', [GestionController::class, 'store'])
    ->middleware('can:registrar_acciones');
    // Solo lectura: la auditoría no se modifica ni se elimina (SEG-AUD-02).
    Route::middleware('can:ver_auditoria')->group(function () {
        Route::get('/auditoria/filtros', [AuditoriaController::class, 'filtros']);
        Route::get('/auditoria', [AuditoriaController::class, 'index']);
        Route::get('/auditoria/{auditoria}', [AuditoriaController::class, 'show'])->whereNumber('auditoria');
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

    Route::get('/configuracion/sincronizacion', [\App\Http\Controllers\Api\ProgramacionMensualController::class, 'index']);
    Route::put('/configuracion/sincronizacion', [\App\Http\Controllers\Api\ProgramacionMensualController::class, 'update']);

    // /muestras/previsualizar antes de /muestras/{muestra}, igual que /cartera/resumen.
    Route::middleware('can:gestionar_seguimiento')->group(function () {
        Route::get('/muestras/previsualizar', [MuestraController::class, 'previsualizar']);
        Route::post('/muestras', [MuestraController::class, 'store']);
        Route::patch('/muestras/{muestra}/estado', [MuestraController::class, 'estado'])->whereNumber('muestra');
        Route::patch('/muestras/{muestra}/periodicidad', [MuestraController::class, 'periodicidad'])->whereNumber('muestra');
        Route::post('/muestras/{muestra}/cortes', [CorteMuestraController::class, 'store'])
            ->whereNumber('muestra')->middleware('throttle:3,1');
    });
    Route::middleware('can:ver_seguimiento')->group(function () {
        Route::get('/muestras', [MuestraController::class, 'index']);
        Route::get('/muestras/{muestra}', [MuestraController::class, 'show'])->whereNumber('muestra');
        Route::get('/muestras/{muestra}/cortes', [CorteMuestraController::class, 'index'])->whereNumber('muestra');
        Route::get('/muestras/{muestra}/comparacion', [CorteMuestraController::class, 'comparacion'])->whereNumber('muestra');
    });

    Route::get('/sincronizacion/importaciones', [\App\Http\Controllers\Api\ImportacionPendientesController::class, 'index'])
        ->middleware('can:ver_sincronizacion');
    Route::get('/sincronizacion/importaciones/{ejecucion}/incidencias', [\App\Http\Controllers\Api\ImportacionPendientesController::class, 'incidencias'])
        ->whereNumber('ejecucion')->middleware('can:ver_sincronizacion');
    Route::post('/sincronizacion/importaciones', [\App\Http\Controllers\Api\ImportacionPendientesController::class, 'store'])
        ->middleware(['can:ver_sincronizacion', 'can:sincronizar']);
    Route::post('/sincronizacion/importaciones/{ejecucion}/reintentar', [\App\Http\Controllers\Api\ImportacionPendientesController::class, 'reintentar'])->whereNumber('ejecucion')->middleware('throttle:6,1');
    Route::post('/sincronizacion/importaciones/{ejecucion}/detener', [\App\Http\Controllers\Api\ImportacionPendientesController::class, 'detener'])
        ->whereNumber('ejecucion')->middleware(['can:ver_sincronizacion', 'can:sincronizar']);
    Route::get('/sincronizacion/cobros', [\App\Http\Controllers\Api\ImportacionCobrosController::class, 'index'])
        ->middleware('can:ver_sincronizacion');
    Route::post('/sincronizacion/cobros', [\App\Http\Controllers\Api\ImportacionCobrosController::class, 'store'])
        ->middleware(['can:ver_sincronizacion', 'can:sincronizar']);
    Route::get('/sincronizacion/cobros/{ejecucion}/incidencias', [\App\Http\Controllers\Api\ImportacionCobrosController::class, 'incidencias'])
        ->whereNumber('ejecucion')->middleware('can:ver_sincronizacion');
    // /sincronizacion/estado antes de /sincronizacion/{sincronizacion}, igual que /cartera/resumen.
    Route::middleware('can:ver_sincronizacion')->group(function () {
        Route::get('/sincronizacion/estado', [SincronizacionController::class, 'estado']);
        Route::get('/sincronizacion', [SincronizacionController::class, 'index']);
        Route::get('/sincronizacion/{sincronizacion}', [SincronizacionController::class, 'show'])->whereNumber('sincronizacion');
    });

    Route::middleware('can:sincronizar')->group(function () {
        Route::post('/sincronizacion/probar', [SincronizacionController::class, 'probar']);
        Route::post('/sincronizacion/ejecutar', [SincronizacionController::class, 'ejecutar'])
            ->middleware('throttle:3,1');
    });

});
