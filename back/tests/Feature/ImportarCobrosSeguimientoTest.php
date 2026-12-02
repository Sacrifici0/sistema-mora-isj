<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ConsultarCobrosSeguimiento;
use App\Models\ConsultaCobrosSeguimiento;
use App\Models\CorteMuestra;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Muestra;
use App\Models\Padron;
use App\Services\Seguimiento\IndicadoresCobrosSeguimiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use App\Services\Seguimiento\PeriodoInstitucionalSeguimiento;
use Carbon\CarbonImmutable;

class ImportarCobrosSeguimientoTest extends TestCase
{
    use RefreshDatabase;

    private Fuente $geo;
    private Fuente $sucive;
    private Muestra $muestra;
    private CorteMuestra $desde;
    private CorteMuestra $hasta;
    private ConsultaCobrosSeguimiento $consulta;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario',
            'services.institucional.password' => 'secreta',
        ]);
        Http::preventStrayRequests();
        $this->geo = Fuente::factory()->create(['nombre' => Fuente::GEO_TRIBUTO]);
        $this->sucive = Fuente::factory()->create(['nombre' => Fuente::SUCIVE]);
        $this->muestra = Muestra::create([
            'nombre' => 'Muestra de prueba', 'criterio' => ['tipo' => 'individual'],
            'estado' => 'activa', 'periodicidad_meses' => 1,
            'estado_generacion' => Muestra::GENERACION_COMPLETADA,
        ]);
        $this->desde = $this->corte('2027-01-01');
        $this->hasta = $this->corte('2027-02-01');
        $this->consulta = $this->nuevaConsulta($this->desde, $this->hasta);
    }

    private function corte(string $fecha): CorteMuestra
{
    $inicio = CarbonImmutable::parse(
        $fecha.' 15:00:00',
        'UTC'
    );

    $fin = $inicio->addMinutes(10);

    $importaciones = [];

    foreach ([$this->geo, $this->sucive] as $fuente) {

        $importacionId = DB::table(
            'importaciones_institucionales'
        )->insertGetId([
            'fuente_id' => $fuente->id,

            'endpoint' => $fuente->is($this->geo)
                ? 'facturas/pendientes'
                : 'sucive/facturas/pendientes',

            'estado' => 'ok',
            'parcial' => false,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
        ]);

        $importaciones[] = [
            'id' => $importacionId,
            'fuente_id' => $fuente->id,
            'fecha_inicio' => $inicio->toIso8601String(),
            'fecha_fin' => $fin->toIso8601String(),
        ];
    }

    return $this->muestra->cortes()->create([
        'fecha_corte' => $fecha,
        'tipo' => CorteMuestra::MANUAL,
        'generado_en' => $fecha.' 15:00:00',
        'importaciones' => $importaciones,
        'sincronizacion_en_curso' => false,
    ]);
}

    private function nuevaConsulta(
    CorteMuestra $desde,
    CorteMuestra $hasta
): ConsultaCobrosSeguimiento {

    return ConsultaCobrosSeguimiento::create([
        'corte_desde_id' => $desde->id,
        'corte_hasta_id' => $hasta->id,

        'version_criterio_temporal' =>
            ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL,

        'periodos_institucionales' =>
            app(PeriodoInstitucionalSeguimiento::class)
                ->calcular($desde, $hasta),

        'fecha_desde' => '2027-01-01',
        'fecha_hasta' => '2027-02-02',

        'estado' => ConsultaCobrosSeguimiento::PENDIENTE,
        'solicitada_en' => now(),
    ]);
}

    private function padron(string $cm, ?Fuente $fuente = null, bool $integrante = true): Padron
    {
        $fuente ??= $this->geo;
        $p = Padron::factory()->create(['cm' => $cm, 'fuente_id' => $fuente->id]);
        $d = Deuda::factory()->vencida(30, 1000)->create([
            'padron_id' => $p->id, 'fuente_id' => $fuente->id, 'estado' => 'pendiente',
        ]);
        if ($integrante) {
            DB::table('muestra_padron')->insert(['muestra_id' => $this->muestra->id, 'padron_id' => $p->id]);
            foreach ([$this->desde, $this->hasta] as $corte) {
                DB::table('corte_padrones')->insert([
                    'corte_id' => $corte->id, 'padron_id' => $p->id, 'deuda_id' => $d->id,
                    'estado_observacion' => 'observada', 'estado_deuda' => 'pendiente',
                    'importe_vencido' => '1000.00', 'dias_mora' => 30, 'evaluaciones' => '[]',
                ]);
            }
        }
        return $p;
    }

    private function fila(string $cm = '1001', string $numero = '500', array $cambios = []): array
    {
        return array_replace([
            'CM' => $cm, 'NUMERO_COBRO' => $numero,
            'FECHA_COBRO' => '2027-01-15 14:00:00',
            'IMPORTE_TOTAL' => '500.25', 'MOTIVO_ANULACION' => 'PAGO',
        ], $cambios);
    }

    private function pagina(array $filas, int $pagina = 1, ?int $total = null): array
    {
        $total ??= count($filas);
        $ultima = max(1, (int) ceil($total / 1000));
        return ['data' => $filas, 'meta' => [
            'total' => $total, 'current_page' => $pagina, 'per_page' => 1000,
            'last_page' => $ultima, 'has_more' => $pagina < $ultima,
        ]];
    }

    private function respuestas(array $geo = [], array $sucive = []): void
    {
        Http::fake([
            'https://institucional.test/api/v1/utec/facturas/canceladas*' => Http::response($this->pagina($geo)),
            'https://institucional.test/api/v1/utec/sucive/facturas/canceladas*' => Http::response($this->pagina($sucive)),
        ]);
    }

    private function ejecutar(): void
    {
        ConsultarCobrosSeguimiento::dispatch($this->consulta->id)
            ->onConnection('seguimiento')->onQueue('seguimiento')->beforeCommit();
        $this->artisan('queue:work', [
            'connection' => 'seguimiento', '--queue' => 'seguimiento', '--once' => true, '--tries' => 1,
        ])->assertSuccessful();
        $this->consulta->refresh();
    }

    private function importacionGeo(): object
    {
        return DB::table('importaciones_cobros')->where('id', $this->consulta->importacion_geo_id)->first();
    }

    private function indicadores(): array
    {
        return app(IndicadoresCobrosSeguimiento::class)->calcular($this->consulta->refresh())['totales'];
    }

    public function test_importa_ambas_fuentes_y_respeta_identidad(): void
    {
        $this->padron('1001');
        $this->padron('1001', $this->sucive);
        $this->respuestas([$this->fila()], [$this->fila()]);
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->assertDatabaseCount('importaciones_cobros', 2);
        $this->assertDatabaseCount('cobros_informados', 2);
        $this->assertDatabaseCount('observaciones_cobros', 2);
        $this->assertSame(2, $this->indicadores()['pago_informado']);
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r['fecha_desde'] === '2027-01-01' && $r['fecha_hasta'] === '2027-02-02' && $r['per_page'] == 1000);
    }

    public function test_procesa_multiples_paginas(): void
    {
        $this->padron('1001');
        $primera = array_map(fn ($n) => $this->fila((string) (2000 + $n)), range(1, 1000));
        Http::fake([
            'https://institucional.test/api/v1/utec/facturas/canceladas*' => Http::sequence()
                ->push($this->pagina($primera, 1, 1001))->push($this->pagina([$this->fila()], 2, 1001)),
            'https://institucional.test/api/v1/utec/sucive/facturas/canceladas*' => Http::response($this->pagina([])),
        ]);
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->assertDatabaseCount('cobros_informados', 1);
        $this->assertDatabaseHas('observaciones_cobros', ['pagina' => 2, 'posicion' => 1]);
        $resumen = json_decode($this->importacionGeo()->resumen, true);
        $this->assertSame(1001, $resumen['recibidos']);
        $this->assertSame(1000, $resumen['fuera_muestra']);
        Http::assertSentCount(3);
    }

    public function test_excluye_padrones_ajenos(): void
    {
        $this->padron('1001');
        $this->padron('1002', integrante: false);
        $this->respuestas([$this->fila(), $this->fila('1002')]);
        $this->ejecutar();
        $this->assertDatabaseCount('cobros_informados', 1);
        $this->assertDatabaseMissing('cobros_informados', ['cm' => '1002']);
        $this->assertSame(1, $this->indicadores()['padrones']);
    }

    public function test_registro_invalido_conserva_evidencia(): void
    {
        $this->padron('1001');
        $this->respuestas([$this->fila(cambios: ['IMPORTE_TOTAL' => 'incorrecto'])]);
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->assertSame('con_incidencias', $this->importacionGeo()->estado);
        $this->assertTrue((bool) $this->importacionGeo()->provisional);
        $this->assertDatabaseCount('cobros_informados', 0);
        $this->assertDatabaseHas('observaciones_cobros', ['resultado' => 'invalido', 'cobro_informado_id' => null]);
        $this->assertSame(1, $this->indicadores()['sin_informacion_confiable']);
    }

    public function test_duplicado_en_misma_pagina_conserva_vinculo(): void
    {
        $this->padron('1001');
        $this->respuestas([$this->fila(), $this->fila()]);
        $this->ejecutar();
        $this->assertDatabaseCount('cobros_informados', 1);
        $id = DB::table('cobros_informados')->value('id');
        $this->assertDatabaseHas('observaciones_cobros', ['resultado' => 'duplicado', 'cobro_informado_id' => $id]);
        $this->assertSame(2, DB::table('observaciones_cobros')->where('cobro_informado_id', $id)->count());
        $this->assertSame(1, $this->indicadores()['pago_informado']);
    }

    public function test_duplicado_entre_paginas(): void
    {
        $this->padron('1001');
        $primera = array_merge([$this->fila()], array_map(fn ($n) => $this->fila((string) (2000 + $n)), range(1, 999)));
        Http::fake([
            'https://institucional.test/api/v1/utec/facturas/canceladas*' => Http::sequence()
                ->push($this->pagina($primera, 1, 1001))->push($this->pagina([$this->fila()], 2, 1001)),
            'https://institucional.test/api/v1/utec/sucive/facturas/canceladas*' => Http::response($this->pagina([])),
        ]);
        $this->ejecutar();
        $this->assertDatabaseCount('cobros_informados', 1);
        $this->assertDatabaseCount('observaciones_cobros', 2);
        $this->assertSame(1, json_decode($this->importacionGeo()->resumen, true)['identidades_repetidas']);
        $this->assertSame('ok', $this->importacionGeo()->estado);
        $this->assertSame(1, $this->indicadores()['pago_informado']);
    }

    public function test_duplicado_contradictorio_no_es_pago(): void
    {
        $this->padron('1001');
        $this->respuestas([$this->fila(), $this->fila(cambios: ['MOTIVO_ANULACION' => 'ERROR ADMINISTRATIVO'])]);
        $this->ejecutar();
        $this->assertSame(0, $this->indicadores()['pago_informado']);
        $this->assertSame(1, $this->indicadores()['indeterminado']);
    }

    public function test_rechaza_fecha_fuera_del_intervalo_api(): void
    {
        $this->padron('1001');
        $this->respuestas([$this->fila(cambios: ['FECHA_COBRO' => '2027-02-02'])]);
        $this->ejecutar();
        $this->assertDatabaseCount('cobros_informados', 0);
        $this->assertDatabaseHas('observaciones_cobros', ['resultado' => 'invalido']);
        $this->assertSame('con_incidencias', $this->importacionGeo()->estado);
    }

    public function test_respuesta_vacia_es_valida(): void
    {
        $this->padron('1001');
        $this->respuestas();
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->assertSame('ok', $this->importacionGeo()->estado);
        $this->assertSame(1, $this->indicadores()['sin_cobros_informados']);
        $this->assertDatabaseCount('observaciones_cobros', 0);
    }

    public function test_error_http_registra_fallo_sin_exponer_cuerpo(): void
    {
        Http::fake(['*' => Http::response('TRAZA_PRIVADA_SIMULADA', 500)]);
        $this->ejecutar();
        $this->assertSame('fallida', $this->consulta->estado);
        $this->assertNotNull($this->consulta->finalizada_en);
        $this->assertDatabaseHas('importaciones_cobros', ['estado' => 'error', 'provisional' => true]);
        $this->assertStringNotContainsString('TRAZA_PRIVADA_SIMULADA', $this->consulta->error);
        $this->assertStringNotContainsString('TRAZA_PRIVADA_SIMULADA', $this->importacionGeo()->error);
        Http::assertSentCount(1);
    }

    public function test_no_modifica_deuda(): void
    {
        $p = $this->padron('1001');
        $antes = (array) DB::table('deudas')->where('padron_id', $p->id)->first();
        $this->respuestas([$this->fila()]);
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->assertSame($antes, (array) DB::table('deudas')->where('padron_id', $p->id)->first());
    }

    public function test_conserva_observaciones_de_consulta_anterior(): void
    {
        $this->padron('1001');
        Http::fakeSequence()->push($this->pagina([$this->fila()]))->push($this->pagina([]))
            ->push($this->pagina([$this->fila(cambios: ['MOTIVO_ANULACION' => 'ERROR ADMINISTRATIVO'])]))->push($this->pagina([]));
        $this->ejecutar();
        $anterior = $this->consulta;
        $this->assertSame(1, $this->indicadores()['pago_informado']);
        $otroCorte = $this->corte('2027-02-01');
        $this->consulta = $this->nuevaConsulta($this->desde, $otroCorte);
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->assertDatabaseCount('cobros_informados', 1);
        $this->assertDatabaseCount('observaciones_cobros', 2);
        $this->assertSame(1, $this->indicadores()['otra_anulacion']);
        $this->assertSame(1, app(IndicadoresCobrosSeguimiento::class)->calcular($anterior->refresh())['totales']['pago_informado']);
    }

    public function test_job_no_reprocesa_consulta_completada(): void
    {
        $this->respuestas();
        $this->ejecutar();
        $this->assertSame('completada', $this->consulta->estado);
        $this->ejecutar();
        Http::assertSentCount(2);
        $this->assertDatabaseCount('importaciones_cobros', 2);
    }

    public function test_job_interrumpido_cierra_importacion_activa(): void
    {
        $id = DB::table('importaciones_cobros')->insertGetId([
            'fuente_id' => $this->geo->id, 'endpoint' => 'facturas/canceladas',
            'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-02-02',
            'estado' => 'en_curso', 'provisional' => true, 'parametros' => '[]', 'fecha_inicio' => now(),
        ]);
        $this->consulta->update(['estado' => 'procesando', 'importacion_geo_id' => $id]);
        (new ConsultarCobrosSeguimiento($this->consulta->id))->failed(new \RuntimeException('Error simulado'));
        $this->assertSame('fallida', $this->consulta->refresh()->estado);
        $this->assertSame('error', $this->importacionGeo()->estado);
        $this->assertNotNull($this->importacionGeo()->fecha_fin);
    }

    public function test_paginacion_incompleta_no_se_considera_exitosa(): void
    {
        Http::fake(['*' => Http::response($this->pagina([], 1, 1))]);
        $this->ejecutar();
        $this->assertSame('fallida', $this->consulta->estado);
        $this->assertSame('error', $this->importacionGeo()->estado);
        $this->assertDatabaseCount('cobros_informados', 0);
    }

    public function test_cada_fuente_consulta_su_propio_periodo(): void
{
    $periodos = $this->consulta->periodos_institucionales;

    $periodos[Fuente::SUCIVE] = array_replace(
        $periodos[Fuente::SUCIVE],
        [
            'inicio' => '2027-01-03T12:00:00-03:00',
            'fin' => '2027-02-04T12:00:00-03:00',
            'fecha_desde' => '2027-01-03',
            'fecha_hasta_exclusiva' => '2027-02-05',
        ]
    );

    $this->consulta->update([
        'periodos_institucionales' => $periodos,
        'fecha_hasta' => '2027-02-05',
    ]);

    $this->respuestas();
    $this->ejecutar();

    $this->assertSame(
        'completada',
        $this->consulta->estado
    );

    Http::assertSentCount(2);

    Http::assertSent(fn ($r) =>
        parse_url($r->url(), PHP_URL_PATH)
            === '/api/v1/utec/facturas/canceladas'
        && $r['fecha_desde'] === '2027-01-01'
        && $r['fecha_hasta'] === '2027-02-02'
    );

    Http::assertSent(fn ($r) =>
        parse_url($r->url(), PHP_URL_PATH)
            === '/api/v1/utec/sucive/facturas/canceladas'
        && $r['fecha_desde'] === '2027-01-03'
        && $r['fecha_hasta'] === '2027-02-05'
    );

    $this->assertDatabaseHas('importaciones_cobros', [
        'fuente_id' => $this->geo->id,
        'fecha_desde' => '2027-01-01',
        'fecha_hasta' => '2027-02-02',
    ]);

    $this->assertDatabaseHas('importaciones_cobros', [
        'fuente_id' => $this->sucive->id,
        'fecha_desde' => '2027-01-03',
        'fecha_hasta' => '2027-02-05',
    ]);
}
public function test_solo_consulta_fuente_con_nueva_importacion(): void
{
    $this->padron('1001', $this->geo);
    $this->padron('1002', $this->sucive);

    $referencias = collect($this->desde->importaciones)
        ->keyBy('fuente_id');

    $importaciones = collect($this->hasta->importaciones)
        ->map(fn ($referencia) =>
            $referencia['fuente_id'] == $this->sucive->id
                ? $referencias->get($this->sucive->id)
                : $referencia
        )
        ->values()
        ->all();

    $this->hasta->update([
        'importaciones' => $importaciones,
    ]);

    $this->consulta->update([
        'periodos_institucionales' =>
            app(PeriodoInstitucionalSeguimiento::class)
                ->calcular(
                    $this->desde,
                    $this->hasta->refresh()
                ),
    ]);

    $this->respuestas();
    $this->ejecutar();

    $this->assertSame(
        'completada',
        $this->consulta->estado
    );

    Http::assertSentCount(1);

    Http::assertNotSent(fn ($r) =>
        str_contains(
            $r->url(),
            '/sucive/facturas/canceladas'
        )
    );

    $this->assertNotNull(
        $this->consulta->importacion_geo_id
    );

    $this->assertNull(
        $this->consulta->importacion_sucive_id
    );

    $this->assertDatabaseCount(
        'importaciones_cobros',
        1
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        2,
        $resultado['padrones']
    );

    $this->assertSame(
        1,
        $resultado['sin_cobros_informados']
    );

    $this->assertSame(
        1,
        $resultado['sin_informacion_confiable']
    );

    $this->assertSame(
        1,
        $resultado['padrones_evaluables']
    );
}

    public function test_duplicados_con_distintas_personas_no_invalidan_fuente(): void
    {
        $this->padron('1001');
        $this->padron('1002');
        $this->respuestas([
            $this->fila(cambios: ['PERSONA' => 'A', 'DOCUMENTO' => '1']),
            $this->fila(cambios: ['PERSONA' => 'B', 'DOCUMENTO' => '2']),
        ]);
        $this->ejecutar();
        $importacion = $this->importacionGeo();
        $resumen = json_decode($importacion->resumen, true);
        $this->assertSame('ok', $importacion->estado);
        $this->assertFalse((bool) $importacion->provisional);
        $this->assertSame(0, $resumen['invalidos']);
        $this->assertSame(1, $resumen['identidades_equivalentes']);
        $this->assertSame(0, $resumen['identidades_contradictorias']);
        $this->assertDatabaseCount('observaciones_cobros', 2);
        $this->assertSame(1, $this->indicadores()['pago_informado']);
        $this->assertSame(1, $this->indicadores()['sin_cobros_informados']);
    }

    public function test_importes_contradictorios_generan_incidencia(): void
    {
        $this->padron('1001');
        $this->respuestas([$this->fila(), $this->fila(cambios: ['IMPORTE_TOTAL' => '900.00'])]);
        $this->ejecutar();
        $this->assertSame('con_incidencias', $this->importacionGeo()->estado);
        $this->assertSame(1, json_decode($this->importacionGeo()->resumen, true)['identidades_contradictorias']);
        $this->assertSame(0, $this->indicadores()['pago_informado']);
        $this->assertSame(1, $this->indicadores()['indeterminado']);
    }

    public function test_importes_numericamente_equivalentes(): void
    {
        $this->padron('1001');
        $this->respuestas([$this->fila(cambios: ['IMPORTE_TOTAL' => '500']), $this->fila(cambios: ['IMPORTE_TOTAL' => '500.00'])]);
        $this->ejecutar();
        $this->assertSame('ok', $this->importacionGeo()->estado);
        $this->assertSame(1, $this->indicadores()['pago_informado']);
    }
}
