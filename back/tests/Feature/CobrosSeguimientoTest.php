<?php

namespace Tests\Feature;

use App\Models\ConsultaCobrosSeguimiento;
use App\Models\CorteMuestra;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Muestra;
use App\Models\Padron;
use App\Services\Seguimiento\IndicadoresCobrosSeguimiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use App\Models\Accion;
use App\Models\TipoAccion;
use App\Jobs\ConsultarCobrosSeguimiento;
use Illuminate\Support\Facades\Queue;
use App\Services\Seguimiento\PeriodoInstitucionalSeguimiento;
use Carbon\CarbonImmutable;

class CobrosSeguimientoTest extends TestCase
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

        $this->geo = Fuente::factory()->create([
            'nombre' => Fuente::GEO_TRIBUTO,
        ]);

        $this->sucive = Fuente::factory()->create([
            'nombre' => Fuente::SUCIVE,
        ]);

        $this->muestra = Muestra::create([
            'nombre' => 'Muestra de prueba de cobros',
            'criterio' => ['tipo' => 'individual'],
            'estado' => 'activa',
            'periodicidad_meses' => 1,
            'estado_generacion' => 'completada',
        ]);

        $this->desde = $this->crearCorte(
            '2027-01-01',
            '2027-01-01 15:00:00'
        );

        $this->hasta = $this->crearCorte(
            '2027-02-01',
            '2027-02-01 15:00:00'
        );

        $this->consulta = ConsultaCobrosSeguimiento::create([
    'corte_desde_id' => $this->desde->id,
    'corte_hasta_id' => $this->hasta->id,

    'version_criterio_temporal' =>
        ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL,

    'periodos_institucionales' =>
        app(PeriodoInstitucionalSeguimiento::class)
            ->calcular($this->desde, $this->hasta),

    'fecha_desde' => '2027-01-01',
    'fecha_hasta' => '2027-02-02',

    'estado' => ConsultaCobrosSeguimiento::COMPLETADA,

    'solicitada_en' => now(),
    'finalizada_en' => now(),

    'importacion_geo_id' => $this->crearImportacion(
        $this->geo
    ),

    'importacion_sucive_id' => $this->crearImportacion(
        $this->sucive
    ),
]);
    }

    public function test_exporta_tres_hojas_para_la_consulta_completada_con_permiso(): void
    {
        $ruta = "/api/muestras/{$this->muestra->id}/cobros/resumen.xlsx?desde={$this->desde->id}&hasta={$this->hasta->id}";
        $this->actingAs($this->usuarioCon('ver_seguimiento'));
        $this->getJson($ruta)->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_seguimiento', 'exportar'));
        $respuesta = $this->get($ruta)->assertOk()->assertDownload();
        $archivo = $respuesta->baseResponse->getFile()->getPathname();
        $lector = new \OpenSpout\Reader\XLSX\Reader();
        try {
            $lector->open($archivo);
            $hojas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                $hojas[] = $hoja->getName();
                $filas = iterator_to_array($hoja->getRowIterator(), false);
                $this->assertNotEmpty($filas);
                if ($hoja->getName() === 'Cobertura por fuente') {
                    $this->assertSame(['01/01/2027 12:00', '01/02/2027 12:00'], array_slice($filas[1]->toArray(), 1, 2));
                }
            }
            $this->assertSame(['Resumen', 'Gestión y pago', 'Cobertura por fuente'], $hojas);
        } finally {
            $lector->close();
            unlink($archivo);
        }
        $this->consulta->update(['estado' => ConsultaCobrosSeguimiento::PENDIENTE]);
        $this->getJson($ruta)->assertConflict();
    }

    private function crearCorte(
    string $fecha,
    string $generadoEn
): CorteMuestra {
    $inicio = CarbonImmutable::parse(
        $generadoEn,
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

    return CorteMuestra::create([
        'muestra_id' => $this->muestra->id,
        'fecha_corte' => $fecha,
        'tipo' => CorteMuestra::MANUAL,
        'generado_en' => $generadoEn,
        'importaciones' => $importaciones,
        'sincronizacion_en_curso' => false,
    ]);
}

    private function crearImportacion(
        Fuente $fuente
    ): int {
        return DB::table('importaciones_cobros')
            ->insertGetId([
                'fuente_id' => $fuente->id,
                'endpoint' => $fuente->is($this->geo)
                    ? 'facturas/canceladas'
                    : 'sucive/facturas/canceladas',
                'fecha_desde' => '2027-01-01',
                'fecha_hasta' => '2027-02-02',
                'estado' => 'ok',
                'provisional' => false,
                'parametros' => json_encode([]),
                'fecha_inicio' => now(),
                'fecha_fin' => now(),
            ]);
    }

    private function crearPadron(
        string $cm,
        ?Fuente $fuente = null,
        bool $integrante = true
    ): Padron {
        $fuente ??= $this->geo;

        $padron = Padron::factory()->create([
            'cm' => $cm,
            'fuente_id' => $fuente->id,
        ]);

        $deuda = Deuda::factory()
            ->vencida(30, 1000)
            ->create([
                'padron_id' => $padron->id,
                'fuente_id' => $fuente->id,
                'estado' => 'pendiente',
            ]);

        if ($integrante) {
            DB::table('muestra_padron')->insert([
                'muestra_id' => $this->muestra->id,
                'padron_id' => $padron->id,
            ]);

            foreach ([$this->desde, $this->hasta] as $corte) {
                DB::table('corte_padrones')->insert([
                    'corte_id' => $corte->id,
                    'padron_id' => $padron->id,
                    'deuda_id' => $deuda->id,
                    'estado_observacion' => 'observada',
                    'estado_deuda' => 'pendiente',
                    'importe_vencido' => '1000.00',
                    'dias_mora' => 30,
                    'evaluaciones' => json_encode([]),
                ]);
            }
        }

        return $padron;
    }

    private function registrarCobro(
        Padron $padron,
        string $fecha,
        ?string $motivo = 'PAGO',
        string $numero = '100'
    ): int {
        $importacionId = $padron->fuente_id === $this->geo->id
            ? $this->consulta->importacion_geo_id
            : $this->consulta->importacion_sucive_id;

        $fechaCobro = substr($fecha, 0, 10);

        $horaCobro = strlen($fecha) > 10
            ? substr($fecha, 11, 8)
            : null;

        $cobroId = DB::table('cobros_informados')
            ->insertGetId([
                'fuente_id' => $padron->fuente_id,
                'padron_id' => $padron->id,
                'cm' => $padron->cm,
                'numero_cobro' => $numero,
                'fecha_cobro' => $fechaCobro,
                'hora_cobro' => $horaCobro,
                'importe_informado' => '500.00',
                'motivo_anulacion' => $motivo,
                'primera_consulta_en' => now(),
                'ultima_consulta_en' => now(),
            ]);

        $posicion = DB::table('observaciones_cobros')
            ->where('importacion_id', $importacionId)
            ->count() + 1;

        DB::table('observaciones_cobros')->insert([
            'importacion_id' => $importacionId,
            'pagina' => 1,
            'posicion' => $posicion,
            'cobro_informado_id' => $cobroId,
            'datos' => json_encode([
                'CM' => $padron->cm,
                'NUMERO_COBRO' => $numero,
                'FECHA_COBRO' => $fecha,
                'IMPORTE_TOTAL' => '500.00',
                'MOTIVO_ANULACION' => $motivo,
            ]),
            'incidencias' => json_encode([]),
            'resultado' => 'almacenado',
            'consultado_en' => now(),
        ]);

        return $cobroId;
    }
    private function registrarGestion(
    Padron $padron,
    string $fechaUtc
): Accion {
    $tipo = TipoAccion::where('nombre', 'Llamada')->first()
    ?? TipoAccion::factory()->create([
        'nombre' => 'Llamada',
    ]);

    return Accion::factory()->create([
        'deuda_id' => Deuda::where(
            'padron_id',
            $padron->id
        )->value('id'),

        'tipo_accion_id' => $tipo->id,
        'fecha_hora' => $fechaUtc,
        'hubo_respuesta' => true,
    ]);
}

    private function indicadores(): ?array
    {
        return app(IndicadoresCobrosSeguimiento::class)
            ->calcular($this->consulta->refresh());
    }

    public function test_pago_informado_sin_gestiones(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-01-15 14:00:00'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            1,
            $resultado['no_gestionados']['pago_informado']
        );

        $this->assertSame(
            0,
            $resultado['gestionados']['padrones']
        );

        $this->assertEquals(
            100,
            $resultado['totales']['porcentaje_pago_informado']
        );
    }

    public function test_pago_sin_hora_en_dia_interior(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-01-15'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            0,
            $resultado['totales']['indeterminado']
        );
    }

    public function test_pago_sin_hora_en_limite_inicial(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-01-01'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            0,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            1,
            $resultado['totales']['indeterminado']
        );
    }

    public function test_pago_posterior_al_cierre_no_se_contabiliza(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-02-01 18:00:00'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            0,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            1,
            $resultado['totales']['indeterminado']
        );
    }

    public function test_anulacion_por_otro_motivo_no_es_pago(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-01-15',
            'ERROR ADMINISTRATIVO'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['otra_anulacion']
        );

        $this->assertSame(
            0,
            $resultado['totales']['pago_informado']
        );
    }

    public function test_motivo_no_informado_es_indeterminado(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-01-15',
            'NO INFORMADO'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['indeterminado']
        );

        $this->assertSame(
            0,
            $resultado['totales']['pago_informado']
        );
    }

    public function test_consulta_completa_sin_cobros(): void
    {
        $this->crearPadron('1001');

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['sin_cobros_informados']
        );

        $this->assertSame(
            0,
            $resultado['totales']['sin_informacion_confiable']
        );
    }

    public function test_consulta_incompleta_sin_cobros(): void
    {
        $this->crearPadron('1001');

        DB::table('importaciones_cobros')
            ->where('id', $this->consulta->importacion_geo_id)
            ->update([
                'estado' => 'con_incidencias',
                'provisional' => true,
            ]);

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['sin_informacion_confiable']
        );

        $this->assertSame(
            0,
            $resultado['totales']['sin_cobros_informados']
        );
    }

    public function test_excluye_padrones_ajenos_a_la_muestra(): void
    {
        $this->crearPadron('1001');

        $externo = $this->crearPadron(
            '1002',
            $this->geo,
            false
        );

        $this->registrarCobro(
            $externo,
            '2027-01-15'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['padrones']
        );

        $this->assertSame(
            0,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            1,
            $resultado['totales']['sin_cobros_informados']
        );
    }

    public function test_consulta_pendiente_no_devuelve_indicadores(): void
    {
        $this->consulta->update([
            'estado' => ConsultaCobrosSeguimiento::PENDIENTE,
        ]);

        $this->assertNull($this->indicadores());
    }

    #[Group('PAG-01')]
    public function test_varios_cobros_no_duplican_el_padron(): void
    {
        $padron = $this->crearPadron('1001');

        $this->registrarCobro(
            $padron,
            '2027-01-10',
            'PAGO',
            '100'
        );

        $this->registrarCobro(
            $padron,
            '2027-01-20',
            'PAGO',
            '200'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['padrones']
        );

        $this->assertSame(
            1,
            $resultado['totales']['pago_informado']
        );
    }

    public function test_indicadores_conservan_la_observacion_historica(): void
    {
        $padron = $this->crearPadron('1001');

        $cobroId = $this->registrarCobro(
            $padron,
            '2027-01-15',
            'PAGO'
        );

        DB::table('cobros_informados')
            ->where('id', $cobroId)
            ->update([
                'motivo_anulacion' => 'ERROR ADMINISTRATIVO',
                'importe_informado' => '900.00',
            ]);

        $resultado = $this->indicadores();

        $this->assertSame(
            1,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            0,
            $resultado['totales']['otra_anulacion']
        );
    }

    public function test_no_confunde_el_mismo_cm_de_distintas_fuentes(): void
    {
        $geo = $this->crearPadron(
            '1001',
            $this->geo
        );

        $this->crearPadron(
            '1001',
            $this->sucive
        );

        $this->registrarCobro(
            $geo,
            '2027-01-15'
        );

        $resultado = $this->indicadores();

        $this->assertSame(
            2,
            $resultado['totales']['padrones']
        );

        $this->assertSame(
            1,
            $resultado['totales']['pago_informado']
        );

        $this->assertSame(
            1,
            $resultado['totales']['sin_cobros_informados']
        );

        $this->assertEquals(
            50,
            $resultado['totales']['porcentaje_pago_informado']
        );
    }

    #[Group('PAG-01')]
    public function test_pago_posterior_a_una_gestion(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarGestion(
        $padron,
        '2027-01-10 13:00:00'
    );

    $this->registrarCobro(
        $padron,
        '2027-01-15 14:00:00'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['gestionados']['padrones']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['pagos_posteriores']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_anteriores']
    );
}
public function test_pago_anterior_a_una_gestion(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarCobro(
        $padron,
        '2027-01-10 14:00:00'
    );

    $this->registrarGestion(
        $padron,
        '2027-01-15 13:00:00'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['gestionados']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['pagos_anteriores']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_posteriores']
    );
}
public function test_pago_y_gestion_el_mismo_dia_sin_hora(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarGestion(
        $padron,
        '2027-01-15 15:00:00'
    );

    $this->registrarCobro(
        $padron,
        '2027-01-15'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['gestionados']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['orden_indeterminado']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_posteriores']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_anteriores']
    );
}
public function test_varias_gestiones_no_duplican_el_padron(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarGestion(
        $padron,
        '2027-01-10 13:00:00'
    );

    $this->registrarGestion(
        $padron,
        '2027-01-12 13:00:00'
    );

    $this->registrarGestion(
        $padron,
        '2027-01-14 13:00:00'
    );

    $this->registrarCobro(
        $padron,
        '2027-01-20'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['gestionados']['padrones']
    );

    $this->assertSame(
        3,
        $resultado['gestionados']['gestiones']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['pagos_posteriores']
    );
}
public function test_gestiones_fuera_del_periodo_no_se_contabilizan(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarGestion(
        $padron,
        '2026-12-30 15:00:00'
    );

    $this->registrarGestion(
        $padron,
        '2027-01-01 15:00:00'
    );

    $this->registrarGestion(
        $padron,
        '2027-02-01 15:00:01'
    );

    $this->registrarCobro(
        $padron,
        '2027-01-15'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        0,
        $resultado['totales']['gestiones']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['padrones']
    );

    $this->assertSame(
        1,
        $resultado['no_gestionados']['pago_informado']
    );
}public function test_gestion_en_limite_superior_pertenece_al_periodo(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarGestion(
        $padron,
        '2027-02-01 15:00:00'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['gestionados']['padrones']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['gestiones']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['sin_cobros_informados']
    );
}
public function test_consulta_de_cobros_exige_sesion(): void
{
    $url = "/api/muestras/{$this->muestra->id}/cobros";

    $this->getJson(
        "$url?desde={$this->desde->id}&hasta={$this->hasta->id}"
    )->assertUnauthorized();

    $this->postJson($url, [
        'desde' => $this->desde->id,
        'hasta' => $this->hasta->id,
    ])->assertUnauthorized();
}
public function test_consulta_de_cobros_exige_permisos(): void
{
    $this->actingAs($this->usuarioCon());

    $url = "/api/muestras/{$this->muestra->id}/cobros";

    $this->getJson(
        "$url?desde={$this->desde->id}&hasta={$this->hasta->id}"
    )->assertForbidden();

    $this->postJson($url, [
        'desde' => $this->desde->id,
        'hasta' => $this->hasta->id,
    ])->assertForbidden();
}
public function test_usuario_de_lectura_puede_ver_pero_no_solicitar(): void
{
    $this->actingAs(
        $this->usuarioCon('ver_seguimiento')
    );

    $url = "/api/muestras/{$this->muestra->id}/cobros";

    $this->getJson(
        "$url?desde={$this->desde->id}&hasta={$this->hasta->id}"
    )
        ->assertOk()
        ->assertJsonPath('data.estado', 'completada')
        ->assertJsonPath('data.cobertura_completa', true);

    $this->postJson($url, [
        'desde' => $this->desde->id,
        'hasta' => $this->hasta->id,
    ])->assertForbidden();
}
public function test_reutiliza_una_consulta_completada(): void
{
    Queue::fake();

    $this->actingAs(
        $this->usuarioCon(
            'ver_seguimiento',
            'gestionar_seguimiento'
        )
    );

    $url = "/api/muestras/{$this->muestra->id}/cobros";

    $this->postJson($url, [
        'desde' => $this->desde->id,
        'hasta' => $this->hasta->id,
    ])
        ->assertOk()
        ->assertJsonPath('data.id', $this->consulta->id)
        ->assertJsonPath('data.estado', 'completada');

    $this->assertDatabaseCount(
        'consultas_cobros_seguimiento',
        1
    );

    Queue::assertNotPushed(
        ConsultarCobrosSeguimiento::class
    );
}
public function test_no_encola_dos_veces_la_misma_consulta(): void
{
    Queue::fake();

    $this->consulta->delete();

    $this->actingAs(
        $this->usuarioCon(
            'ver_seguimiento',
            'gestionar_seguimiento'
        )
    );

    $url = "/api/muestras/{$this->muestra->id}/cobros";

    $datos = [
        'desde' => $this->desde->id,
        'hasta' => $this->hasta->id,
    ];

    $primera = $this->postJson($url, $datos)
        ->assertStatus(202)
        ->assertJsonPath('data.estado', 'pendiente')
        ->assertJsonPath('data.indicadores', null);

    $segunda = $this->postJson($url, $datos)
        ->assertStatus(202);

    $this->assertSame(
        $primera->json('data.id'),
        $segunda->json('data.id')
    );

    $this->assertDatabaseCount(
        'consultas_cobros_seguimiento',
        1
    );

    Queue::assertPushed(
        ConsultarCobrosSeguimiento::class,
        1
    );
}
public function test_rechaza_cortes_en_orden_incorrecto(): void
{
    Queue::fake();

    $this->actingAs(
        $this->usuarioCon(
            'ver_seguimiento',
            'gestionar_seguimiento'
        )
    );

    $url = "/api/muestras/{$this->muestra->id}/cobros";

    $this->postJson($url, [
        'desde' => $this->hasta->id,
        'hasta' => $this->desde->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('hasta');

    Queue::assertNotPushed(
        ConsultarCobrosSeguimiento::class
    );
}
private function duplicarObservacion(
    int $cobroId,
    array $cambios = [],
    string $resultado = 'almacenado'
): void {
    $original = DB::table('observaciones_cobros')
        ->where('cobro_informado_id', $cobroId)
        ->first();

    $datos = json_decode(
        $original->datos,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    DB::table('observaciones_cobros')->insert([
        'importacion_id' => $original->importacion_id,
        'pagina' => 2,
        'posicion' => 1,
        'cobro_informado_id' => $cobroId,
        'datos' => json_encode([
            ...$datos,
            ...$cambios,
        ], JSON_THROW_ON_ERROR),
        'incidencias' => json_encode([]),
        'resultado' => $resultado,
        'consultado_en' => now(),
    ]);

    DB::table('importaciones_cobros')
        ->where('id', $original->importacion_id)
        ->update([
            'estado' => 'con_incidencias',
            'provisional' => true,
        ]);
}
public function test_duplicado_identico_no_duplica_el_pago(): void
{
    $padron = $this->crearPadron('1001');

    $cobroId = $this->registrarCobro(
        $padron,
        '2027-01-15 14:00:00'
    );

    $this->duplicarObservacion($cobroId);

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['totales']['padrones']
    );

    $this->assertSame(
        1,
        $resultado['totales']['pago_informado']
    );

    $this->assertSame(
        0,
        $resultado['totales']['indeterminado']
    );
}
public function test_duplicado_con_motivos_contradictorios(): void
{
    $padron = $this->crearPadron('1001');

    $cobroId = $this->registrarCobro(
        $padron,
        '2027-01-15 14:00:00',
        'PAGO'
    );

    $this->duplicarObservacion($cobroId, [
        'MOTIVO_ANULACION' => 'ERROR ADMINISTRATIVO',
    ]);

    $resultado = $this->indicadores();

    $this->assertSame(
        0,
        $resultado['totales']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['totales']['indeterminado']
    );
}

public function test_duplicado_con_horarios_contradictorios(): void
{
    $padron = $this->crearPadron('1001');

    $this->registrarGestion(
        $padron,
        '2027-01-15 15:00:00'
    );

    $cobroId = $this->registrarCobro(
        $padron,
        '2027-01-15 10:00:00'
    );

    $this->duplicarObservacion($cobroId, [
        'FECHA_COBRO' => '2027-01-15 18:00:00',
    ]);

    $resultado = $this->indicadores();

    $this->assertSame(
        0,
        $resultado['gestionados']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['indeterminado']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_posteriores']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_anteriores']
    );
}
public function test_otro_pago_valido_conserva_la_evidencia(): void
{
    $padron = $this->crearPadron('1001');

    $cobroId = $this->registrarCobro(
        $padron,
        '2027-01-10',
        'PAGO',
        '100'
    );

    $this->duplicarObservacion($cobroId, [
        'MOTIVO_ANULACION' => 'ERROR ADMINISTRATIVO',
    ]);

    $this->registrarCobro(
        $padron,
        '2027-01-20',
        'PAGO',
        '200'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['totales']['padrones']
    );

    $this->assertSame(
        1,
        $resultado['totales']['pago_informado']
    );
}
public function test_observacion_marcada_como_duplicado_detecta_contradiccion(): void
{
    $padron = $this->crearPadron('1001');

    $cobroId = $this->registrarCobro(
        $padron,
        '2027-01-15 14:00:00',
        'PAGO'
    );

    $this->duplicarObservacion(
        $cobroId,
        [
            'MOTIVO_ANULACION' => 'ERROR ADMINISTRATIVO',
        ],
        'duplicado'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        0,
        $resultado['totales']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['totales']['indeterminado']
    );
}
public function test_conserva_consulta_de_version_anterior(): void
{
    Queue::fake();

    $this->consulta->update([
        'version_criterio_temporal' => 1,
        'periodos_institucionales' => null,
    ]);

    $anterior = $this->consulta->refresh()->getAttributes();

    $this->actingAs(
        $this->usuarioCon(
            'ver_seguimiento',
            'gestionar_seguimiento'
        )
    );

    $respuesta = $this->postJson(
        "/api/muestras/{$this->muestra->id}/cobros",
        [
            'desde' => $this->desde->id,
            'hasta' => $this->hasta->id,
        ]
    )
        ->assertStatus(202)
        ->assertJsonPath('data.estado', 'pendiente')
        ->assertJsonPath(
            'data.version_criterio_temporal',
            ConsultaCobrosSeguimiento::VERSION_CRITERIO_TEMPORAL
        );

    $this->assertNotEquals(
        $this->consulta->id,
        $respuesta->json('data.id')
    );

    $this->assertDatabaseCount(
        'consultas_cobros_seguimiento',
        2
    );

    $this->assertSame(
        $anterior,
        $this->consulta->refresh()->getAttributes()
    );

    Queue::assertPushed(
        ConsultarCobrosSeguimiento::class,
        1
    );
}
public function test_rechaza_consulta_si_version_anterior_esta_activa(): void
{
    Queue::fake();

    $this->consulta->update([
        'version_criterio_temporal' => 1,
        'periodos_institucionales' => null,
        'estado' => ConsultaCobrosSeguimiento::PROCESANDO,
        'finalizada_en' => null,
    ]);

    $this->actingAs(
        $this->usuarioCon(
            'ver_seguimiento',
            'gestionar_seguimiento'
        )
    );

    $this->postJson(
        "/api/muestras/{$this->muestra->id}/cobros",
        [
            'desde' => $this->desde->id,
            'hasta' => $this->hasta->id,
        ]
    )
        ->assertStatus(422)
        ->assertJsonValidationErrors(['consulta']);

    $this->assertDatabaseCount(
        'consultas_cobros_seguimiento',
        1
    );

    Queue::assertNotPushed(
        ConsultarCobrosSeguimiento::class
    );
}
public function test_no_devuelve_consulta_de_version_anterior(): void
{
    $this->consulta->update([
        'version_criterio_temporal' => 1,
        'periodos_institucionales' => null,
    ]);

    $this->actingAs(
        $this->usuarioCon('ver_seguimiento')
    );

    $url = "/api/muestras/{$this->muestra->id}/cobros"
        ."?desde={$this->desde->id}"
        ."&hasta={$this->hasta->id}";

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data', null)
        ->assertJsonStructure([
            'data',
            'periodos_institucionales',
        ]);

    $this->assertDatabaseCount(
        'consultas_cobros_seguimiento',
        1
    );
}
public function test_no_encola_consulta_sin_nuevas_importaciones(): void
{
    Queue::fake();

    $this->consulta->delete();

    $this->hasta->update([
        'importaciones' => $this->desde->importaciones,
    ]);

    $this->actingAs(
        $this->usuarioCon(
            'ver_seguimiento',
            'gestionar_seguimiento',
            'exportar'
        )
    );

    $this->postJson(
        "/api/muestras/{$this->muestra->id}/cobros",
        [
            'desde' => $this->desde->id,
            'hasta' => $this->hasta->id,
        ]
    )
        ->assertStatus(422)
        ->assertJsonValidationErrors('periodo');

    $ruta = "/api/muestras/{$this->muestra->id}/cobros/resumen.xlsx?desde={$this->desde->id}&hasta={$this->hasta->id}";
    $archivo = $this->get($ruta)->assertOk()->assertDownload()->baseResponse->getFile();
    unlink($archivo->getPathname());

    $this->assertDatabaseCount(
        'consultas_cobros_seguimiento',
        0
    );

    Queue::assertNotPushed(
        ConsultarCobrosSeguimiento::class
    );
}
public function test_pago_anterior_a_generacion_de_muestra(): void
{
    $padron = $this->crearPadron('1001');

    $this->desde->update([
        'fecha_corte' => '2027-01-05',
        'generado_en' => '2027-01-05 15:00:00',
    ]);

    $this->registrarCobro(
        $padron,
        '2027-01-03 14:00:00'
    );

    // Gestión anterior a la generación de la muestra.
    $this->registrarGestion(
        $padron,
        '2027-01-04 15:00:00'
    );

    // Gestión dentro del período de seguimiento.
    $this->registrarGestion(
        $padron,
        '2027-01-10 15:00:00'
    );

    $resultado = $this->indicadores();

    $this->assertSame(
        1,
        $resultado['totales']['pago_informado']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['padrones']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['gestiones']
    );

    $this->assertSame(
        1,
        $resultado['gestionados']['pagos_anteriores']
    );

    $this->assertSame(
        0,
        $resultado['gestionados']['pagos_posteriores']
    );
}
public function test_porcentaje_excluye_padrones_no_evaluables(): void
{
    $conPago = $this->crearPadron('1001');

    $this->crearPadron('1002');

    $indeterminado = $this->crearPadron('1003');

    $this->crearPadron('1004', $this->sucive);

    $otraAnulacion = $this->crearPadron('1005');

    $this->registrarCobro(
        $conPago,
        '2027-01-15',
        'PAGO'
    );

    $this->registrarCobro(
        $indeterminado,
        '2027-01-15',
        'NO INFORMADO'
    );

    $this->registrarCobro(
        $otraAnulacion,
        '2027-01-15',
        'ERROR ADMINISTRATIVO'
    );

    DB::table('importaciones_cobros')
        ->where('id', $this->consulta->importacion_sucive_id)
        ->update([
            'estado' => 'con_incidencias',
            'provisional' => true,
        ]);

    $resultado = $this->indicadores()['totales'];

    $this->assertSame(5, $resultado['padrones']);

    $this->assertSame(1, $resultado['pago_informado']);

    $this->assertSame(1, $resultado['otra_anulacion']);

    $this->assertSame(1, $resultado['indeterminado']);

    $this->assertSame(1, $resultado['sin_cobros_informados']);

    $this->assertSame(1, $resultado['sin_informacion_confiable']);

    $this->assertSame(3, $resultado['padrones_evaluables']);

    $this->assertSame(2, $resultado['padrones_no_evaluables']);

    $this->assertEquals(
        33.33,
        $resultado['porcentaje_pago_informado']
    );
}
public function test_porcentaje_es_nulo_sin_padrones_evaluables(): void
{
    $indeterminado = $this->crearPadron('1001');

    $this->crearPadron('1002', $this->sucive);

    $this->registrarCobro(
        $indeterminado,
        '2027-01-15',
        'NO INFORMADO'
    );

    DB::table('importaciones_cobros')
        ->where('id', $this->consulta->importacion_sucive_id)
        ->update([
            'estado' => 'con_incidencias',
            'provisional' => true,
        ]);

    $resultado = $this->indicadores()['totales'];

    $this->assertSame(
        2,
        $resultado['padrones']
    );

    $this->assertSame(
        0,
        $resultado['padrones_evaluables']
    );

    $this->assertSame(
        2,
        $resultado['padrones_no_evaluables']
    );

    $this->assertNull(
        $resultado['porcentaje_pago_informado']
    );
}


}
