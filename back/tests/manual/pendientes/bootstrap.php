<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('La validación requiere configuración sin caché.');
}
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || ! preg_match('/^mora_validacion_pendientes_[a-z0-9_]+$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Usá APP_ENV=testing y una base exclusiva mora_validacion_pendientes_*.');
}
config(['services.institucional.base_url' => getenv('VALIDACION_URL'),
    'services.institucional.usuario' => 'sintetico', 'services.institucional.password' => 'sintetico',
    'services.institucional.documentos_ficticios' => false,
    'broadcasting.default' => 'null', 'cache.default' => 'array', 'queue.default' => 'database']);
DB::disableQueryLog();
