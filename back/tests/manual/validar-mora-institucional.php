<?php

// Ejecutar únicamente sobre una copia desechable de la base institucional local.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Deuda;
use App\Models\ConfiguracionMora;
use App\Models\User;
use App\Models\Rol;
use App\Models\Permiso;
use App\Services\Cartera\MoraActual;
use App\Services\Cartera\ClasificacionDeudor;
use App\Services\Cartera\CarteraService;
use Illuminate\Support\Facades\DB;

if (!str_starts_with(DB::connection()->getDatabaseName(), 'mora_validacion_')) {
    throw new RuntimeException('Se requiere una base desechable mora_validacion_.');
}
$comprobar = function (bool $condicion, string $mensaje): void {
    if (!$condicion) throw new RuntimeException($mensaje);
};
$mora = app(MoraActual::class);
$perfiles = ConfiguracionMora::all();
$general = $perfiles->firstWhere('clase_deudor_id', null);
$total = $multiclase = $sinClase = 0;
$huella = fn () => DB::selectOne("SELECT md5(string_agg(row_to_json(d)::text, '' ORDER BY id)) AS hash FROM deudas d")->hash;
$antes = $huella();
$historial = DB::table('historial_mora')->count();
foreach ($mora->proyectar(Deuda::query())->with('padron')->get() as $deuda) {
    $vista = $mora->presentar($deuda, $deuda->padron->pad_tipo);
    $esperadas = ClasificacionDeudor::clasificar($deuda->padron->pad_tipo, $deuda->tributos_informados);
    $comprobar(array_column($esperadas, 'codigo') === array_column($vista['clasificaciones_deudor'], 'codigo'), 'Diferencia entre clasificación PHP y SQL.');
    $fecha = $deuda->fecha_primera_vencida?->format('Y-m-d');
    $hoy = new DateTimeImmutable(now('America/Montevideo')->toDateString());
    $dias = $fecha === null || $fecha > $hoy->format('Y-m-d') ? null : (int) (new DateTimeImmutable($fecha))->diff($hoy)->format('%a');
    $comprobar($dias === $deuda->dias_mora, 'Diferencia en días de mora.');
    foreach ($vista['clasificaciones_deudor'] as $clase) {
        $perfil = $perfiles->firstWhere('clase_deudor_id', $clase['id']) ?? $general;
        $nivel = $dias === null || !$perfil ? null : ($dias <= $perfil->temprana_hasta ? 1 : ($dias <= $perfil->inicial_hasta ? 2 : 3));
        $comprobar($nivel === ($clase['segmento']['nivel'] ?? null), 'Diferencia en segmento por clase.');
    }
    $total++;
    $multiclase += count($esperadas) > 1;
    $sinClase += count($esperadas) === 0;
}
$resumen = app(CarteraService::class)->resumen([]);
$suma = DB::selectOne('SELECT SUM(importe_vencido)::text AS importe, COUNT(DISTINCT padron_id) AS padrones FROM deudas');
$comprobar($suma->importe === $resumen['deuda_vencida'], 'Importe duplicado en resumen.');
$comprobar((int) $suma->padrones === $resumen['padrones'], 'Padrones duplicados.');
$comprobar($antes === $huella() && $historial === DB::table('historial_mora')->count(), 'La consulta modificó deudas o historial.');
echo json_encode(['deudas' => $total, 'institucionales' => $resumen['institucionales'], 'multiclase' => $multiclase, 'sin_clase' => $sinClase, 'clasificacion_php_sql' => 'ok', 'dias_y_segmentos' => 'ok', 'total_sin_duplicacion' => 'ok', 'lecturas_sin_escrituras' => 'ok'], JSON_PRETTY_PRINT).PHP_EOL;

// Usuarios exclusivos de esta copia para comprobar dos sesiones y permisos reales.
foreach (['editor' => ['ver_cartera', 'administrar_clasificaciones_mora', 'administrar_tipos_accion', 'registrar_acciones'], 'lector' => ['ver_cartera']] as $nombre => $permisos) {
    $rol = Rol::firstOrCreate(['nombre' => 'VALIDACION_'.strtoupper($nombre)]);
    $rol->permisos()->sync(Permiso::whereIn('nombre', $permisos)->pluck('id'));
    $usuario = User::updateOrCreate(['email' => $nombre.'@validacion.example.test'], ['name' => 'Validación '.$nombre, 'password' => 'Validacion-S3-local-2026!', 'estado' => 'activo']);
    $usuario->roles()->sync([$rol->id]);
}
