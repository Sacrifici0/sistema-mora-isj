<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$modo = $argv[1] ?? 'volumen';
$cantidad = filter_var($argv[2] ?? ($modo === 'volumen' ? 120000 : 2001), FILTER_VALIDATE_INT);
if (! in_array($modo, ['volumen', 'recuperacion'], true) || $cantidad < 1001 || $cantidad > 900000) {
    throw new RuntimeException('Uso: php tests/manual/pendientes/validar.php volumen|recuperacion [1001..900000]');
}
$directorio = $argv[3] ?? storage_path('app/validacion-pendientes-'.date('Ymd-His'));
if (! is_dir($directorio) && ! mkdir($directorio, 0775, true)) {
    throw new RuntimeException('No se pudo crear el directorio de resultados.');
}
$directorio = realpath($directorio);
Artisan::call('migrate', ['--force' => true]);
foreach (['ejecuciones_sincronizacion', 'deudas', 'jobs', 'contribuyentes'] as $tabla) {
    if (DB::table($tabla)->exists()) {
        throw new RuntimeException('La base de validación debe estar vacía. No se eliminan datos automáticamente.');
    }
}
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $socket) {
    throw new RuntimeException($error);
}
$direccion = stream_socket_get_name($socket, false);
fclose($socket);
$entorno = ['VALIDACION_URL' => 'http://'.$direccion, 'VALIDACION_ESTADO' => $directorio.'/estado.json',
    'VALIDACION_PETICIONES' => $directorio.'/peticiones.jsonl', 'VALIDACION_BARRERA' => $directorio.'/barrera'];
foreach ($entorno as $clave => $valor) {
    putenv("{$clave}={$valor}");
}
$servidor = new Process([PHP_BINARY, '-S', $direccion, __DIR__.'/router.php'], base_path(), $entorno);
$servidor->disableOutput();
$servidor->start();
$worker = null;
$informe = ['modo' => $modo, 'cantidad_por_origen' => $cantidad, 'php' => PHP_VERSION,
    'postgres' => DB::selectOne('SHOW server_version')->server_version,
    'iniciado_en' => date(DATE_ATOM), 'etapas' => []];
$comprobar = static function (bool $valor, string $mensaje): void {
    if (! $valor) {
        throw new RuntimeException($mensaje);
    }
};
$servicio = app(EjecucionesSincronizacion::class);
$usuario = User::create(['name' => 'Validación de pendientes', 'email' => 'pendientes@example.test', 'password' => bin2hex(random_bytes(20)), 'estado' => 'activo']);
$rol = Rol::create(['nombre' => 'VALIDACION_PENDIENTES']);
$rol->permisos()->sync(array_map(fn ($nombre) => Permiso::firstOrCreate(['nombre' => $nombre])->id, ['ver_sincronizacion', 'sincronizar']));
$usuario->roles()->sync([$rol->id]);
$medir = static function (): array {
    $salida = [];
    foreach (['deudas', 'padrones', 'contribuyentes', 'contactos', 'observaciones_institucionales', 'versiones_pendientes_institucionales', 'revisiones_pendientes'] as $tabla) {
        $salida[$tabla] = ['filas' => DB::table($tabla)->count(),
            'bytes_con_indices' => (int) DB::selectOne('SELECT pg_total_relation_size(?::regclass) AS bytes', [$tabla])->bytes];
    }

    return $salida;
};
$etapa = function (string $nombre, string $escenario, array $fallo = [], ?int $reintento = null) use (&$worker, &$informe, $entorno, $directorio, $cantidad, $servicio, $usuario, $comprobar, $medir): int {
    file_put_contents($entorno['VALIDACION_ESTADO'], json_encode(['cantidad' => $cantidad, 'escenario' => $escenario, ...$fallo], JSON_THROW_ON_ERROR));
    file_put_contents($entorno['VALIDACION_PETICIONES'], '');
    if (is_file($entorno['VALIDACION_BARRERA'])) {
        unlink($entorno['VALIDACION_BARRERA']);
    }
    if (is_file($entorno['VALIDACION_BARRERA'].'.liberar')) {
        unlink($entorno['VALIDACION_BARRERA'].'.liberar');
    }
    if ($nombre === 'repeticion_mensual') {
        DB::table('programacion_mensual')->where('id', 1)->update(['activa' => true, 'dia' => 1, 'hora' => '00:00']);
        $programadores = [];
        for ($i = 0; $i < 2; $i++) {
            $proceso = new Process([PHP_BINARY, __DIR__.'/worker.php', 'programar'], base_path(), $entorno);
            $proceso->start();
            $programadores[] = $proceso;
        }
        foreach ($programadores as $proceso) {
            $proceso->wait();
            $comprobar($proceso->isSuccessful(), 'Falló un proceso del scheduler: '.$proceso->getErrorOutput());
        }
        $id = DB::table('ejecuciones_sincronizacion')->max('id');
        Artisan::call('sincronizacion:mensual');
        $comprobar(DB::table('jobs')->where('queue', 'institucional')->count() === 1, 'El scheduler duplicó el período.');
    } else {
        $resultado = $reintento === null ? $servicio->iniciar($usuario) : $servicio->reintentar($reintento, $usuario);
        $comprobar($resultado['nueva'], 'No se inició una ejecución nueva.');
        $id = $resultado['ejecucion']['id'];
    }
    $comprobar(! $servicio->iniciar($usuario)['nueva'], 'Se permitió superponer una carga manual.');
    $antes = $medir();
    $archivoMetricas = $directorio.'/'.$nombre.'-worker.json';
    $worker = new Process([PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/worker.php'], base_path(), [...$entorno, 'VALIDACION_METRICAS' => $archivoMetricas]);
    $worker->setTimeout(21700);
    $worker->start();
    if (($fallo['fallo'] ?? '') === 'interrupcion') {
        $limite = microtime(true) + 180;
        while (! is_file($entorno['VALIDACION_BARRERA'])) {
            $comprobar($worker->isRunning() && microtime(true) < $limite, 'El worker no alcanzó la barrera de interrupción.');
            usleep(50000);
        }
        $competidor = new Process([PHP_BINARY, __DIR__.'/worker.php'], base_path(), [...$entorno, 'VALIDACION_METRICAS' => $directorio.'/'.$nombre.'-competidor.json']);
        $competidor->setTimeout(10);
        $competidor->mustRun();
        $comprobar(DB::table('jobs')->where('queue', 'institucional')->count() === 1, 'El segundo worker consumió un trabajo reservado.');
        $worker->signal(9);
        $worker->wait();
        file_put_contents($entorno['VALIDACION_BARRERA'].'.liberar', 'lista');
        $comprobar(DB::table('observaciones_institucionales as o')->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')->where('i.ejecucion_id', $id)->count() === ($fallo['fallo_origen'] === 'Geo Tributo' ? 1000 : $cantidad + 1000), 'Se perdió una página confirmada.');
        $comprobar(DB::table('revisiones_pendientes')->count() === 0, 'Una interrupción generó ausencias.');
        DB::table('ejecuciones_sincronizacion')->where('id', $id)->update(['vence_en' => now()->subMinute()]);
        $comprobar($servicio->recuperarInterrumpidas() === 1, 'No se recuperó la ejecución interrumpida.');
        $comprobar($servicio->recuperarInterrumpidas() === 0, 'La recuperación no fue idempotente.');
        // El trabajo muerto permanece reservado: se conserva como evidencia en otra cola.
        DB::table('jobs')->where('queue', 'institucional')->update(['queue' => 'validacion-interrumpidos']);
    } else {
        $worker->wait();
        $comprobar($worker->isSuccessful(), 'Falló el proceso worker: '.$worker->getErrorOutput().$worker->getOutput());
    }
    // Se conserva el encolado automático de revisiones, sin consumir canceladas en esta validación.
    DB::table('jobs')->where('payload', 'like', '%ConsultarCobrosRevision%')->update(['queue' => 'validacion-canceladas']);
    $resultado = $servicio->obtener($id);
    $comprobar($resultado['estado'] === ($fallo ? 'error' : 'ok'), 'Estado inesperado: '.json_encode($resultado));
    $peticiones = array_map(fn ($linea) => json_decode($linea, true, flags: JSON_THROW_ON_ERROR), file($entorno['VALIDACION_PETICIONES'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    if ($reintento !== null) {
        foreach (array_keys($resultado['origenes']) as $origen) {
            $primera = array_values(array_filter($peticiones, fn ($p) => $p['origen'] === $origen))[0];
            $comprobar($primera['pagina'] === 1, 'El reintento no comenzó desde la primera página.');
        }
    }
    $informe['etapas'][$nombre] = ['ejecucion' => $resultado,
        'metricas_worker' => is_file($archivoMetricas) ? json_decode(file_get_contents($archivoMetricas), true) : null,
        'peticiones' => $peticiones, 'antes' => $antes, 'despues' => $medir()];
    file_put_contents($directorio.'/informe.json', json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    echo $nombre.': '.$resultado['estado'].PHP_EOL;

    return $id;
};
try {
    $lista = false;
    for ($intento = 0; $intento < 100; $intento++) {
        if (@file_get_contents('http://'.$direccion.'/salud') === 'ok') {
            $lista = true;
            break;
        }
        usleep(50000);
    }
    $comprobar($lista, 'No inició la API simulada.');
    if ($modo === 'volumen') {
        $etapa('inicial', 'inicial');
        $comprobar(DB::table('deudas')->count() === 2 * $cantidad, 'Cantidad inicial de deudas incorrecta.');
        $comprobar(DB::table('contribuyentes')->count() === $cantidad, 'Identidades duplicadas entre orígenes.');
        $contactos = DB::table('contactos')->count();
        $etapa('repeticion_mensual', 'inicial');
        $comprobar(DB::table('versiones_pendientes_institucionales')->count() === 2 * $cantidad, 'La repetición duplicó versiones.');
        $comprobar(DB::table('observaciones_institucionales')->count() === 4 * $cantidad, 'Se perdieron consultas de la repetición.');
        $etapa('cambios', 'cambios');
        $comprobar(DB::table('versiones_pendientes_institucionales')->count() === 2 * ($cantidad + intdiv($cantidad, 100)), 'Cantidad de versiones modificadas incorrecta.');
        $saldos = DB::table('deudas')->sum('importe_vencido');
        $etapa('ausencias', 'ausencias');
        $comprobar(DB::table('revisiones_pendientes')->where('estado', 'abierta')->count() === 2 * intdiv($cantidad, 100), 'Cantidad de ausencias incorrecta.');
        $comprobar(DB::table('deudas')->sum('importe_vencido') === $saldos, 'La ausencia modificó saldos.');
        $etapa('reapariciones', 'cambios');
        $comprobar(DB::table('revisiones_pendientes')->where('estado', 'finalizada_reaparicion')->count() === 2 * intdiv($cantidad, 100), 'No se cerraron las revisiones por reaparición.');
        $comprobar(DB::table('deudas')->whereNotNull('ausencia_detectada_en')->count() === 0, 'Persisten ausencias tras la reaparición.');
        $comprobar(DB::table('versiones_pendientes_institucionales')->count() === 2 * ($cantidad + intdiv($cantidad, 100)), 'La reaparición duplicó evidencia.');
        $comprobar(DB::table('observaciones_institucionales')->count() === 10 * $cantidad - 2 * intdiv($cantidad, 100), 'Cantidad final de observaciones incorrecta.');
        $comprobar(DB::table('deudas')->count() === 2 * $cantidad && DB::table('contactos')->count() === $contactos, 'La reimportación duplicó entidades.');
    } else {
        foreach (['Geo Tributo', 'SUCIVE'] as $origen) {
            $id = $etapa('interrupcion_'.$origen, 'inicial', ['fallo' => 'interrupcion', 'fallo_origen' => $origen]);
            $nuevo = $etapa('recuperacion_'.$origen, 'inicial', reintento: $id);
            $esperados = $origen === 'SUCIVE' ? ['SUCIVE'] : ['Geo Tributo', 'SUCIVE'];
            $comprobar(array_keys($servicio->obtener($nuevo)['origenes']) === $esperados, 'Se repitió un origen ya completado.');
        }
        foreach (['http', 'json'] as $fallo) {
            $id = $etapa('fallo_'.$fallo, 'inicial', ['fallo' => $fallo, 'fallo_origen' => 'SUCIVE']);
            $comprobar(DB::table('revisiones_pendientes')->count() === 0, 'Una descarga fallida generó ausencias.');
            $etapa('reintento_'.$fallo, 'inicial', reintento: $id);
        }
        $comprobar(DB::table('deudas')->count() === 2 * $cantidad, 'La recuperación duplicó deudas.');
        $comprobar(DB::table('versiones_pendientes_institucionales')->count() === 2 * $cantidad, 'La recuperación duplicó versiones.');
    }
    $informe['resultado'] = 'aprobado';
} catch (Throwable $error) {
    $informe['resultado'] = 'fallido';
    $informe['error'] = $error->getMessage();
    throw $error;
} finally {
    file_put_contents($entorno['VALIDACION_BARRERA'].'.liberar', 'lista');
    if ($worker?->isRunning()) {
        $worker->stop(1, 9);
    }
    $servidor->stop();
    $informe['finalizado_en'] = date(DATE_ATOM);
    file_put_contents($directorio.'/informe.json', json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    echo 'Informe: '.$directorio.'/informe.json'.PHP_EOL;
}
