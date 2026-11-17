<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Fuente;
use App\Models\Padron;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class ImportadorCobros
{
    /** Cada cuántas filas proyectadas se renueva la vigencia de la ejecución. */
    public const LATIDO = 200;

    public function __construct(private readonly ClienteInstitucional $cliente) {}

    /** Hasta es exclusivo. Cada día/origen queda registrado como un intento independiente. */
    public function importar(string $desde, string $hasta, string $origen = 'ambos', int $porPagina = 100, ?int $usuarioId = null, ?int $ejecucionId = null, ?\Closure $progreso = null, ?\Closure $vigente = null, array $filtros = [], bool $reintentarHttp = true): array
    {
        foreach ([$desde, $hasta] as $fecha) {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fecha, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
                throw new InvalidArgumentException('Las fechas deben ser válidas y tener formato AAAA-MM-DD.');
            }
        }
        if ($hasta <= $desde || $hasta > CarbonImmutable::tomorrow('America/Montevideo')->toDateString()) {
            throw new InvalidArgumentException('La fecha final debe ser posterior a la inicial y no superar mañana (límite exclusivo).');
        }
        if (! in_array($origen, ['ambos', ...Fuente::INSTITUCIONALES], true) || $porPagina < 1 || $porPagina > 1000) {
            throw new InvalidArgumentException('Origen o cantidad por página inválidos.');
        }
        if ($filtros !== []) {
            if (array_diff(array_keys($filtros), ['cm', 'numero_padron'])
                || CobroInstitucional::identificador($filtros['cm'] ?? null) === null
                || $origen === 'ambos') {
                throw new InvalidArgumentException('Los cobros de cartera requieren un CM válido y un origen específico.');
            }

            return [$this->importarDia($origen, $desde, $hasta, $porPagina, $usuarioId, $ejecucionId, $progreso, $vigente, $filtros, $reintentarHttp)];
        }
        $resultados = [];
        for ($dia = CarbonImmutable::parse($desde, 'America/Montevideo'); $dia->toDateString() < $hasta; $dia = $dia->addDay()) {
            foreach ($origen === 'ambos' ? Fuente::INSTITUCIONALES : [$origen] as $fuente) {
                $resultados[] = $this->importarDia($fuente, $dia->toDateString(), $dia->addDay()->toDateString(), $porPagina, $usuarioId, $ejecucionId, $progreso, $vigente);
            }
        }

        return $resultados;
    }

    private function importarDia(string $origen, string $desde, string $hasta, int $cantidad, ?int $usuarioId, ?int $ejecucionId, ?\Closure $progreso, ?\Closure $vigente, array $filtros = [], bool $reintentarHttp = true): array
    {
        $fuente = Fuente::firstOrCreate(['nombre' => $origen], ['tipo' => 'externa', 'estado' => 'activo']);
        $inicio = now();
        $endpoint = $origen === Fuente::GEO_TRIBUTO ? 'facturas/canceladas' : 'sucive/facturas/canceladas';
        $provisional = $hasta > CarbonImmutable::today('America/Montevideo')->toDateString();
        $id = DB::table('importaciones_cobros')->insertGetId([
            'fuente_id' => $fuente->id, 'usuario_id' => $usuarioId, 'endpoint' => $endpoint,
            'ejecucion_id' => $ejecucionId,
            'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'fecha_inicio' => $inicio,
            'provisional' => $provisional, 'documentos_ficticios' => config('services.institucional.documentos_ficticios', false),
            'parametros' => json_encode([...$filtros, 'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'per_page' => $cantidad, 'include_total' => true]),
        ]);
        $resumen = ['paginas' => 0, 'recibidas' => 0, 'creadas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'rechazadas' => 0, 'con_incidencias' => 0];
        $error = null;
        $transitorio = false;
        try {
            $vigente?->__invoke();
            $progreso?->__invoke($id, $resumen);
            $alCambiarTotal = function (int $anterior, int $nuevo, int $pagina) use (&$resumen) {
                $resumen['avisos'][] = "El total informado cambió de {$anterior} a {$nuevo} en la página {$pagina}; puede haber registros omitidos o repetidos.";
            };
            // Primero conservar todas las páginas; no proyectar una respuesta incompleta.
            foreach ($this->cliente->paginasCobros($origen, $desde, $hasta, $cantidad, $filtros, $alCambiarTotal, reintentarHttp: $reintentarHttp) as $pagina => $filas) {
                $vigente?->__invoke();
                DB::transaction(function () use ($id, $pagina, $filas) {
                    foreach ($filas as $posicion => $fila) {
                        DB::table('observaciones_cobros')->insert([
                            'importacion_id' => $id, 'pagina' => $pagina, 'posicion' => $posicion + 1,
                            'datos' => json_encode($fila, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            'incidencias' => '[]', 'resultado' => 'recibida', 'consultado_en' => now(),
                        ]);
                    }
                });
                $resumen['paginas']++;
                $resumen['recibidas'] += count($filas);
                DB::table('importaciones_cobros')->where('id', $id)->update(['resumen' => json_encode($resumen)]);
                $progreso?->__invoke($id, $resumen);
            }
            $resumen = DB::transaction(function () use ($id, $fuente, $desde, $hasta, $inicio, $resumen, $vigente, $filtros) {
                $vigente?->__invoke();
                DB::select('SELECT pg_advisory_xact_lock(271026, 5)');
                // El contrato admite una sola fila por CM en la ventana: detectarlo entre páginas.
                $cms = [];
                foreach (DB::table('observaciones_cobros')->where('importacion_id', $id)->orderBy('id')->cursor() as $observacion) {
                    $fila = json_decode($observacion->datos, true);
                    $cm = is_array($fila) ? CobroInstitucional::identificador($fila['CM'] ?? null) : null;
                    if ($cm !== null) {
                        $cms[$cm] = ($cms[$cm] ?? 0) + 1;
                    }
                }
                // ponytail: una sola transacción (todo o nada, serializada por el advisory lock);
                // el latido renueva `vence_en` para que la recuperación no la dé por interrumpida.
                $proyectadas = 0;
                foreach (DB::table('observaciones_cobros')->where('importacion_id', $id)->orderBy('id')->cursor() as $observacion) {
                    if (++$proyectadas % self::LATIDO === 0) {
                        $vigente?->__invoke();
                    }
                    $fila = json_decode($observacion->datos, true);
                    $incidencias = CobroInstitucional::validar($fila);
                    $cm = is_array($fila) ? CobroInstitucional::identificador($fila['CM'] ?? null) : null;
                    if ($filtros !== [] && $cm !== CobroInstitucional::identificador($filtros['cm'])) {
                        $incidencias[] = 'El CM del cobro no corresponde al padrón consultado.';
                    }
                    if (isset($filtros['numero_padron']) && self::padron($fila['NUMERO_PADRON'] ?? null) !== self::padron($filtros['numero_padron'])) {
                        $incidencias[] = 'El número de padrón del cobro no corresponde al consultado.';
                    }
                    if ($cm !== null && $cms[$cm] > 1) {
                        $incidencias[] = 'CM repetido en el período; no se eligió una fila arbitrariamente.';
                    }
                    if ($incidencias === [] && (substr($fila['FECHA_COBRO'], 0, 10) < $desde || substr($fila['FECHA_COBRO'], 0, 10) >= $hasta)) {
                        $incidencias[] = 'La fecha del cobro no pertenece al período consultado.';
                    }
                    $resultado = 'rechazadas';
                    $cobroId = null;
                    if ($incidencias === []) {
                        [$resultado, $cobroId] = $this->guardar($fuente->id, $fila, $inicio, $incidencias);
                    }
                    $resumen[$resultado]++;
                    if ($incidencias !== []) {
                        $resumen['con_incidencias']++;
                    }
                    DB::table('observaciones_cobros')->where('id', $observacion->id)->update([
                        'resultado' => $resultado, 'cobro_informado_id' => $cobroId,
                        'incidencias' => json_encode($incidencias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }

                return $resumen;
            });
            $estado = $resumen['con_incidencias'] || isset($resumen['avisos']) ? 'con_incidencias' : 'ok';
        } catch (Throwable $e) {
            $transitorio = $e instanceof ConnectionException || ($e instanceof RequestException && in_array($e->response->status(), [408, 429, 500, 502, 503, 504], true));
            $estado = 'error';
            $error = match (true) {
                $e instanceof RequestException => 'El servicio institucional respondió con error (HTTP '.$e->response->status().').',
                $e instanceof ConnectionException => 'No se pudo conectar con el servicio institucional.',
                $e instanceof \UnexpectedValueException => 'La respuesta institucional está incompleta o tiene un formato inesperado.',
                default => 'No se pudo completar la importación. Revisá la configuración y la integridad de los datos.',
            };
        }
        DB::table('importaciones_cobros')->where('id', $id)->update([
            'estado' => $estado, 'resumen' => json_encode($resumen), 'error' => $error, 'fecha_fin' => now(),
        ]);

        return compact('id', 'origen', 'desde', 'hasta', 'estado', 'provisional', 'resumen', 'error', 'transitorio');
    }

    public static function padron(mixed $valor): ?string
    {
        if ((! is_string($valor) && ! is_int($valor)) || trim((string) $valor) === '') {
            return null;
        }
        $valor = trim((string) $valor);

        return ctype_digit($valor) ? (ltrim($valor, '0') ?: '0') : $valor;
    }

    private function guardar(int $fuenteId, array $fila, CarbonInterface $inicio, array &$incidencias): array
    {
        $datos = CobroInstitucional::proyectar($fila);
        $clave = ['fuente_id' => $fuenteId, 'cm' => $datos['cm'], 'numero_cobro' => $datos['numero_cobro'], 'fecha_cobro' => $datos['fecha_cobro']];
        $existente = DB::table('cobros_informados')->where($clave)->first();
        if ($existente && CarbonImmutable::parse($existente->ultima_consulta_en)->greaterThan($inicio)) {
            $incidencias[] = 'Existe una consulta posterior; se conserva su información.';

            return ['rechazadas', $existente->id];
        }
        if (DB::table('cobros_informados')->where('fuente_id', $fuenteId)->where('cm', $datos['cm'])
            ->where('numero_cobro', $datos['numero_cobro'])->where('fecha_cobro', '!=', $datos['fecha_cobro'])->exists()) {
            $incidencias[] = 'El número de cobro también fue informado en otra fecha; requiere revisión.';
        }
        $padronId = Padron::where('fuente_id', $fuenteId)->where('cm', $datos['cm'])->value('id');
        if ($padronId === null) {
            $incidencias[] = 'Padrón todavía no importado; cobro pendiente de vinculación.';
        }
        $valores = ['hora_cobro' => $datos['hora_cobro'], 'importe_informado' => $datos['importe_informado'],
            'motivo_anulacion' => $datos['motivo_anulacion'],
            'padron_id' => $padronId, 'ultima_consulta_en' => $inicio];
        if (! $existente) {
            $id = DB::table('cobros_informados')->insertGetId([...$clave, ...$valores, 'primera_consulta_en' => $inicio]);

            return ['creadas', $id];
        }
        $igualImporte = $existente->importe_informado === null || $datos['importe_informado'] === null
            ? $existente->importe_informado === $datos['importe_informado']
            : bccomp($existente->importe_informado, $datos['importe_informado'], 2) === 0;
        $igual = $igualImporte && $existente->hora_cobro === $datos['hora_cobro'] && $existente->padron_id === $padronId
            && $existente->motivo_anulacion === $datos['motivo_anulacion'];
        DB::table('cobros_informados')->where('id', $existente->id)->update($valores);

        return [$igual ? 'sin_cambios' : 'actualizadas', $existente->id];
    }
}
