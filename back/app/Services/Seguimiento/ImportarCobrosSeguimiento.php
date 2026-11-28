<?php

declare(strict_types=1);

namespace App\Services\Seguimiento;

use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\CobroInstitucional;
use App\Models\ConsultaCobrosSeguimiento;
use App\Models\Fuente;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ImportarCobrosSeguimiento
{
    public function __construct(
        private readonly ClienteInstitucional $cliente
    ) {}

    public function importar(
    ConsultaCobrosSeguimiento $consulta
): void {
    if (
        $consulta->version_criterio_temporal
        !== ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL
    ) {
        throw new RuntimeException(
            'La consulta utiliza un criterio temporal desactualizado.'
        );
    }

    $periodos = $consulta->periodos_institucionales ?? [];

    $consultados = 0;

    foreach (Fuente::INSTITUCIONALES as $origen) {
        $periodo = $periodos[$origen] ?? null;

        if (
            !$periodo
            || $periodo['estado'] !== 'disponible'
        ) {
            continue;
        }

        $desde = $periodo['fecha_desde'] ?? null;

        $hasta = $periodo['fecha_hasta_exclusiva'] ?? null;

        if (
            !$desde
            || !$hasta
            || $desde >= $hasta
        ) {
            throw new RuntimeException(
                'El período institucional de '
                .$origen.' no es válido.'
            );
        }

        $this->importarOrigen(
            $consulta,
            $origen,
            $desde,
            $hasta
        );

        $consultados++;
    }

    if ($consultados === 0) {
        throw new RuntimeException(
            'No existen períodos institucionales disponibles.'
        );
    }
}

    private function importarOrigen(
        ConsultaCobrosSeguimiento $consulta,
        string $origen,
        string $desde,
        string $hasta
    ): void {
        $fuente = Fuente::query()
            ->where('nombre', $origen)
            ->firstOrFail();

        $endpoint = match ($origen) {
            Fuente::GEO_TRIBUTO => 'facturas/canceladas',
            Fuente::SUCIVE => 'sucive/facturas/canceladas',
        };

        $campoImportacion = match ($origen) {
            Fuente::GEO_TRIBUTO => 'importacion_geo_id',
            Fuente::SUCIVE => 'importacion_sucive_id',
        };

        $importacionId = DB::transaction(
            function () use (
                $consulta,
                $fuente,
                $endpoint,
                $desde,
                $hasta,
                $campoImportacion
            ) {
                $id = DB::table('importaciones_cobros')
                    ->insertGetId([
                        'fuente_id' => $fuente->id,
                        'usuario_id' => $consulta->usuario_id,
                        'endpoint' => $endpoint,
                        'fecha_desde' => $desde,
                        'fecha_hasta' => $hasta,
                        'estado' => 'en_curso',
                        'provisional' => true,
                        'parametros' => json_encode([
    'tipo' => 'seguimiento',

    'consulta_id' => $consulta->id,

    'version_criterio_temporal' =>
        $consulta->version_criterio_temporal,

    'periodo_institucional' =>
        $consulta->periodos_institucionales[$fuente->nombre],

], JSON_THROW_ON_ERROR),
                        'fecha_inicio' => now(),
                    ]);

                $consulta->update([
                    $campoImportacion => $id,
                ]);

                return $id;
            }
        );

        $resumen = [
            'recibidos' => 0,
            'pertenecientes_muestra' => 0,
            'fuera_muestra' => 0,
            'invalidos' => 0,
            'almacenados' => 0,
        ];

        try {
            foreach (
                $this->cliente->paginasCobros(
                    $origen,
                    $desde,
                    $hasta,
                    1000
                ) as $pagina => $filas
            ) {
                $this->procesarPagina(
    $consulta,
    $fuente->id,
    $importacionId,
    $pagina,
    $filas,
    $desde,
    $hasta,
    $resumen
);
            }
            $duplicados = DB::table('observaciones_cobros')
                ->where('importacion_id', $importacionId)
                ->whereNotNull('cobro_informado_id')
                ->whereIn('resultado', ['almacenado', 'duplicado'])
                ->select('cobro_informado_id')
                ->selectRaw(<<<'SQL'
                    COUNT(DISTINCT jsonb_build_array(
                        datos->>'FECHA_COBRO',
                        UPPER(TRIM(COALESCE(datos->>'MOTIVO_ANULACION', ''))),
                        CAST(datos->>'IMPORTE_TOTAL' AS numeric)
                    )) AS versiones
                    SQL)
                ->groupBy('cobro_informado_id')
                ->havingRaw('COUNT(*) > 1');

            $resumen['identidades_repetidas'] = DB::query()
                ->fromSub(clone $duplicados, 'duplicados')->count();
            $resumen['identidades_contradictorias'] = DB::query()
                ->fromSub($duplicados, 'duplicados')->where('versiones', '>', 1)->count();
            $resumen['identidades_equivalentes'] = $resumen['identidades_repetidas']
                - $resumen['identidades_contradictorias'];

            $tieneIncidencias = $resumen['invalidos'] > 0
                || $resumen['identidades_contradictorias'] > 0;

            DB::table('importaciones_cobros')
                ->where('id', $importacionId)
                ->update([
                    'estado' => $tieneIncidencias
    ? 'con_incidencias'
    : 'ok',

'provisional' => $tieneIncidencias,
                    'resumen' => json_encode(
                        $resumen,
                        JSON_THROW_ON_ERROR
                    ),
                    'fecha_fin' => now(),
                ]);
        } catch (Throwable $exception) {
            DB::table('importaciones_cobros')
                ->where('id', $importacionId)
                ->update([
                    'estado' => 'error',
                    'provisional' => true,
                    'error' => 'No se completó la importación de cobros.',
                    'resumen' => json_encode(
                        $resumen,
                        JSON_THROW_ON_ERROR
                    ),
                    'fecha_fin' => now(),
                ]);

            throw new RuntimeException(
                'No se pudo completar la consulta de cobros de '
                .$origen.'.'
            );
        }
    }

    private function procesarPagina(
    ConsultaCobrosSeguimiento $consulta,
    int $fuenteId,
    int $importacionId,
    int $pagina,
    array $filas,
    string $desde,
    string $hasta,
    array &$resumen
): void {

    $cms = collect($filas)
        ->filter(fn ($fila) => is_array($fila))
        ->map(fn ($fila) =>
            CobroInstitucional::identificador(
                $fila['CM'] ?? null
            )
        )
        ->filter(fn ($cm) => $cm !== null)
        ->unique()
        ->values();

    $padrones = DB::table('corte_padrones as cp')
        ->join('padrones as p', 'p.id', '=', 'cp.padron_id')
        ->where('cp.corte_id', $consulta->corte_desde_id)
        ->where('p.fuente_id', $fuenteId)
        ->whereIn('p.cm', $cms)
        ->pluck('p.id', 'p.cm');

    DB::transaction(function () use (
        $filas,
        $padrones,
        $fuenteId,
        $importacionId,
        $pagina,
        $desde,
        $hasta,
        &$resumen
    ) {
        $ahora = now();

        $cobros = [];
        $observaciones = [];

        $incrementos = [
            'recibidos' => 0,
            'pertenecientes_muestra' => 0,
            'fuera_muestra' => 0,
            'invalidos' => 0,
            'almacenados' => 0,
        ];

        foreach ($filas as $posicion => $fila) {
            $incrementos['recibidos']++;

            $incidencias = CobroInstitucional::validar($fila);

            $cm = is_array($fila)
                ? CobroInstitucional::identificador(
                    $fila['CM'] ?? null
                )
                : null;

            $padronId = $cm !== null
                ? $padrones->get($cm)
                : null;

            $clave = null;
            $cobro = null;

            if ($incidencias === []) {
                $cobro = CobroInstitucional::proyectar($fila);

                if (
                    $cobro['fecha_cobro'] < $desde
                    || $cobro['fecha_cobro'] >= $hasta
                ) {
                    $incidencias[] =
                        'El cobro está fuera del período solicitado.';
                }
            }

            if ($incidencias !== []) {
                $incrementos['invalidos']++;
                $resultado = 'invalido';

            } elseif ($padronId === null) {
                $incrementos['fuera_muestra']++;

                continue;

            } else {
                $incrementos['pertenecientes_muestra']++;

                $clave = $this->claveCobro($cobro);

                $registro = [
                    ...$cobro,
                    'fuente_id' => $fuenteId,
                    'padron_id' => $padronId,
                    'primera_consulta_en' => $ahora,
                    'ultima_consulta_en' => $ahora,
                ];

                if (isset($cobros[$clave])) {
    $incidencias[] =
        'Identidad de cobro repetida en la página.';

    $resultado = 'duplicado';
} else {
    $cobros[$clave] = $registro;

    $resultado = 'almacenado';
    $incrementos['almacenados']++;
}
            }

            $observaciones[] = [
                'clave_cobro' => $clave,
                'importacion_id' => $importacionId,
                'pagina' => $pagina,
                'posicion' => $posicion + 1,
                'cobro_informado_id' => null,
                'datos' => json_encode(
                    $fila,
                    JSON_THROW_ON_ERROR
                ),
                'incidencias' => json_encode(
                    $incidencias,
                    JSON_THROW_ON_ERROR
                ),
                'resultado' => $resultado,
                'consultado_en' => $ahora,
            ];
        }

        $identificadores = [];

        if ($cobros !== []) {
            DB::table('cobros_informados')->upsert(
                array_values($cobros),
                [
                    'fuente_id',
                    'cm',
                    'numero_cobro',
                    'fecha_cobro',
                ],
                [
                    'padron_id',
                    'hora_cobro',
                    'importe_informado',
                    'motivo_anulacion',
                    'ultima_consulta_en',
                ]
            );

            $tuplas = [];
            $parametros = [];

            foreach ($cobros as $cobro) {
                $tuplas[] = '(?, ?, CAST(? AS date))';

                $parametros[] = $cobro['cm'];
                $parametros[] = $cobro['numero_cobro'];
                $parametros[] = $cobro['fecha_cobro'];
            }

            $registros = DB::table('cobros_informados')
                ->where('fuente_id', $fuenteId)
                ->whereRaw(
                    '(cm, numero_cobro, fecha_cobro) IN ('
                    .implode(', ', $tuplas).')',
                    $parametros
                )
                ->get([
                    'id',
                    'cm',
                    'numero_cobro',
                    'fecha_cobro',
                ]);

            foreach ($registros as $registro) {
                $clave = $this->claveCobro(
                    (array) $registro
                );

                $identificadores[$clave] = $registro->id;
            }

            if (count($identificadores) !== count($cobros)) {
                throw new RuntimeException(
                    'No se pudieron recuperar todos los cobros almacenados.'
                );
            }
        }

        foreach ($observaciones as &$observacion) {
            $clave = $observacion['clave_cobro'];

            if ($clave !== null) {
                $observacion['cobro_informado_id'] =
                    $identificadores[$clave];
            }

            unset($observacion['clave_cobro']);
        }

        unset($observacion);

        if ($observaciones !== []) {
            DB::table('observaciones_cobros')
                ->insert($observaciones);
        }

        foreach ($incrementos as $campo => $cantidad) {
            $resumen[$campo] += $cantidad;
        }
    });
}
private function claveCobro(array $cobro): string
{
    return implode('|', [
        $cobro['cm'],
        $cobro['numero_cobro'],
        $cobro['fecha_cobro'],
    ]);
}
}
