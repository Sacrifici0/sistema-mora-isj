<?php

declare(strict_types=1);

require __DIR__.'/bootstrap.php';

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (($argv[1] ?? '') === 'programar') {
    exit(Artisan::call('sincronizacion:mensual'));
}

$consultas = $escrituras = 0;
$sqlMs = 0.0;
DB::listen(function (QueryExecuted $evento) use (&$consultas, &$escrituras, &$sqlMs) {
    $consultas++;
    $escrituras += (int) preg_match('/^\s*(insert|update|delete)\b/i', $evento->sql);
    $sqlMs += $evento->time;
});
$inicio = hrtime(true);
$codigo = Artisan::call('queue:work', ['connection' => 'institucional', '--queue' => 'institucional', '--once' => true, '--tries' => 1, '--sleep' => 0, '--memory' => 512]);
file_put_contents(getenv('VALIDACION_METRICAS'), json_encode([
    'segundos' => (hrtime(true) - $inicio) / 1e9, 'memoria_pico_bytes' => memory_get_peak_usage(true),
    'consultas_sql' => $consultas, 'sentencias_escritura' => $escrituras, 'sql_ms' => $sqlMs,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
echo Artisan::output();
exit($codigo);
