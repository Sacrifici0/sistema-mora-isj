<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ImportadorPendientes;
use App\Models\Accion;
use App\Models\Auditoria;
use App\Models\CorteMuestra;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Muestra;
use App\Models\Padron;
use App\Models\TipoAccion;
use App\Services\Seguimiento\GenerarCorte;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SeguimientoTest extends TestCase
{
    use RefreshDatabase;

    private Fuente $fuente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\ClasificacionesMoraSeeder::class);
        $this->fuente = Fuente::factory()->create(['nombre' => 'Geo Tributo']);
        $this->actingAs($this->usuarioCon('ver_seguimiento', 'gestionar_seguimiento'));
    }

    private function padron(string $cm, float $importe = 1000, int $dias = 20): Padron
    {
        $padron = Padron::factory()->create(['cm' => $cm, 'fuente_id' => $this->fuente->id]);
        Deuda::factory()->vencida($dias, $importe)->create(['padron_id' => $padron->id, 'fuente_id' => $this->fuente->id]);

        return $padron;
    }

    /** @param  array<string, list<string>>  $observaciones  CM => incidencias */
    private function importacion(array $observaciones, bool $parcial = false, string $estado = 'ok'): int
    {
        $id = DB::table('importaciones_institucionales')->insertGetId([
            'fuente_id' => $this->fuente->id, 'endpoint' => 'facturas/pendientes', 'estado' => $estado,
            'parcial' => $parcial, 'limite' => null, 'fecha_inicio' => now(), 'fecha_fin' => now(),
        ]);
        $posicion = 0;
        foreach ($observaciones as $cm => $incidencias) {
            DB::table('observaciones_institucionales')->insert([
                'importacion_id' => $id, 'posicion' => ++$posicion, 'cm' => $cm,
                'version_id' => \App\Integrations\Institucional\VersionesPendiente::guardar($this->fuente->id, 'facturas/pendientes', (string) $cm, '{}'),
                'incidencias' => json_encode($incidencias), 'resultado' => $incidencias === [] ? 'actualizadas' : 'pendiente',
            ]);
        }

        return $id;
    }

private function procesarJobSeguimiento(): void
{
    $this->artisan('queue:work', [
        'connection' => 'seguimiento',
        '--queue' => 'seguimiento',
        '--once' => true,
        '--tries' => 1,
    ])->assertSuccessful();
}

private function crearMuestra(array $padrones): Muestra
{
    $id = $this->postJson('/api/muestras', [
        'nombre' => 'Muestra',
        'tipo' => 'individual',
        'padron_ids' => array_map(fn ($p) => $p->id, $padrones),
    ])->assertStatus(202)->json('data.id');

    $muestra = Muestra::findOrFail($id);

    $this->assertSame(
        Muestra::GENERACION_PENDIENTE,
        $muestra->estado_generacion
    );

    $this->procesarJobSeguimiento();

    $muestra->refresh();

    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $muestra->estado_generacion
    );

    $this->assertCount(1, $muestra->cortes);

    return $muestra;
}

    private function fila(CorteMuestra|int $corte, Padron $padron): object
    {
        return DB::table('corte_padrones')->where('corte_id', is_int($corte) ? $corte : $corte->id)->where('padron_id', $padron->id)->first();
    }

    private function corteManual(Muestra $muestra): CorteMuestra
    {
        Carbon::setTestNow(now()->addMinute());

        return app(GenerarCorte::class)->generar($muestra, CorteMuestra::MANUAL);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_exige_sesion_y_permisos(): void
    {
        $padron = $this->padron('1');
        $muestra = $this->crearMuestra([$padron]);

        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/muestras')->assertForbidden();
        $this->getJson("/api/muestras/{$muestra->id}/cortes")->assertForbidden();

        $this->actingAs($this->usuarioCon('ver_seguimiento'));
        $this->getJson('/api/muestras')->assertOk();
        $this->getJson('/api/muestras/previsualizar?desde=2026-01-01&hasta=2026-02-01')->assertForbidden();
        $this->postJson('/api/muestras', [])->assertForbidden();
        $this->postJson("/api/muestras/{$muestra->id}/cortes")->assertForbidden();
        $this->patchJson("/api/muestras/{$muestra->id}/estado", ['estado' => 'archivada'])->assertForbidden();
    }

    public function test_sin_sesion_responde_401(): void
    {
        Auth::forgetGuards();

        $this->getJson('/api/muestras')->assertUnauthorized();
    }

    public function test_la_muestra_individual_valida_padrones_y_genera_linea_base(): void
    {
        $padron = $this->padron('1');

        $this->postJson('/api/muestras', ['nombre' => 'X', 'tipo' => 'individual', 'padron_ids' => [$padron->id, 999999]])
            ->assertUnprocessable()->assertJsonValidationErrors('padron_ids');
        $this->postJson('/api/muestras', ['nombre' => 'X', 'tipo' => 'individual', 'padron_ids' => [$padron->id], 'desde' => '2026-01-01', 'hasta' => '2026-01-02'])
            ->assertUnprocessable();
        $this->postJson('/api/muestras', ['nombre' => 'X', 'tipo' => 'individual'])->assertUnprocessable();

        $muestra = $this->crearMuestra([$padron]);

        $this->assertSame(1, $muestra->cortes()->count());
        $this->assertSame([$padron->id], $muestra->padrones()->pluck('padrones.id')->all());
    }

    public function test_la_muestra_de_cartera_deja_integrantes_fijos(): void
{
    $geo = $this->padron('1', 1000);
    Deuda::where('padron_id', $geo->id)->update([
    'estado' => 'pendiente',
]);

    $sucive = Fuente::factory()->create([
        'nombre' => 'SUCIVE',
    ]);

    $vehiculo = Padron::factory()->create([
        'cm' => '2',
        'fuente_id' => $sucive->id,
    ]);

    Deuda::factory()->vencida(30, 2000)->create([
    'padron_id' => $vehiculo->id,
    'fuente_id' => $sucive->id,
    'estado' => 'pendiente',
]);

    // Padrón que no aparece en la última importación.
    $ausente = $this->padron('3', 500);

Deuda::where('padron_id', $ausente->id)->update([
    'estado' => 'pendiente',
]);

    $this->importacion(['1' => []]);

    $importacionSucive = DB::table(
        'importaciones_institucionales'
    )->insertGetId([
        'fuente_id' => $sucive->id,
        'endpoint' => 'sucive/facturas/pendientes',
        'estado' => 'ok',
        'parcial' => false,
        'limite' => null,
        'fecha_inicio' => now(),
        'fecha_fin' => now(),
    ]);

    DB::table('observaciones_institucionales')->insert([
        'importacion_id' => $importacionSucive,
        'posicion' => 1,
        'cm' => '2',
        'version_id' =>
            \App\Integrations\Institucional\VersionesPendiente::guardar(
                $sucive->id,
                'sucive/facturas/pendientes',
                '2',
                '{}'
            ),
        'incidencias' => '[]',
        'resultado' => 'actualizadas',
    ]);

    $this->getJson('/api/muestras/previsualizar')
        ->assertOk()
        ->assertJsonPath('padrones', 2);

    $id = $this->postJson('/api/muestras', [
        'nombre' => 'Toda la cartera',
        'tipo' => 'cartera',
    ])->assertStatus(202)->json('data.id');

    $this->procesarJobSeguimiento();

    $muestra = Muestra::findOrFail($id);


    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $muestra->estado_generacion
    );

    $this->assertEqualsCanonicalizing(
        [$geo->id, $vehiculo->id],
        $muestra->padrones()->pluck('padrones.id')->all()
    );

    $this->assertSame(1, $muestra->cortes()->count());

    // Ingresa un nuevo padrón después de crear la muestra.
    $nuevo = $this->padron('4', 3000);

Deuda::where('padron_id', $nuevo->id)->update([
    'estado' => 'pendiente',
]);
    $this->importacion([
        '1' => [],
        '4' => [],
    ]);

    $corte = $this->corteManual($muestra);

    $this->assertEqualsCanonicalizing(
        [$geo->id, $vehiculo->id],
        DB::table('corte_padrones')
            ->where('corte_id', $corte->id)
            ->pluck('padron_id')
            ->all()
    );
}

    public function test_rechaza_la_creacion_por_rango(): void
{
    $this->postJson('/api/muestras', [
        'nombre' => 'Rango',
        'tipo' => 'rango',
        'desde' => '2000-01-01',
        'hasta' => '2000-01-02',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('tipo');
}

public function test_cartera_requiere_importaciones_completas(): void
{
    $this->padron('1');

    $this->importacion(['1' => []]);

    Fuente::factory()->create([
        'nombre' => 'SUCIVE',
    ]);

    $this->getJson('/api/muestras/previsualizar')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cartera');

    $this->postJson('/api/muestras', [
        'nombre' => 'Cartera incompleta',
        'tipo' => 'cartera',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('cartera');
}

    public function test_el_corte_no_cambia_si_despues_cambian_la_deuda_o_las_reglas(): void
    {
        $padron = $this->padron('1', 1000, 20);
        $muestra = $this->crearMuestra([$padron]);
        $corte = $muestra->cortes()->first();
        $antes = $this->fila($corte, $padron);

        Deuda::where('padron_id', $padron->id)->update(['importe_vencido' => 5, 'fecha_primera_vencida' => '2000-01-01']);
        DB::table('configuraciones_mora')->update(['temprana_hasta' => 1, 'inicial_hasta' => 2, 'version' => 99]);

        $this->assertEquals($antes, $this->fila($corte, $padron));
        $this->assertSame('1000.00', $antes->importe_vencido);
        $this->assertSame(20, $antes->dias_mora);

        $nuevo = $this->corteManual($muestra);
        $this->assertSame('5.00', $this->fila($nuevo, $padron)->importe_vencido);
        $this->assertSame(3, $this->fila($nuevo, $padron)->nivel_segmento);
    }

    public function test_estados_de_observacion(): void
    {
        $observado = $this->padron('1', 100);
        $conIncidencia = $this->padron('2', 200);
        $ausente = $this->padron('3', 400);
        $local = Padron::factory()->create(['cm' => 'L', 'fuente_id' => null]);
        Deuda::factory()->vencida(10, 800)->create(['padron_id' => $local->id, 'fuente_id' => null]);

        $this->importacion(['1' => [], '2' => ['Formato de documento inválido.']]);


        $muestra = $this->crearMuestra([$observado, $conIncidencia, $ausente, $local]);
        $corte = $muestra->cortes()->first();

        $this->assertSame('observada', $this->fila($corte, $observado)->estado_observacion);
        $this->assertSame('observada', $this->fila($corte, $conIncidencia)->estado_observacion);
        $this->assertSame('no_observada', $this->fila($corte, $ausente)->estado_observacion);
        $this->assertSame('sin_referencia', $this->fila($corte, $local)->estado_observacion);

        $indicadores = $this->getJson("/api/muestras/{$muestra->id}/cortes")->assertOk()->json('data.0.indicadores');
        $this->assertSame('1100.00', $indicadores['deuda_informada'], 'El ausente no suma.');
        $this->assertSame(1, $indicadores['no_observados']);
    }
    public function test_una_importacion_fallida_invalida_la_referencia_anterior(): void
{
    $observado = $this->padron('1');
    $ausente = $this->padron('2');

    $this->importacion(['1' => []]);

    $this->importacion([], estado: 'error');

    $muestra = $this->crearMuestra([
        $observado,
        $ausente,
    ]);

    $corte = $muestra->cortes()->first();

    $this->assertSame(
        'sin_referencia',
        $this->fila($corte, $observado)->estado_observacion
    );

    $this->assertSame(
        'sin_referencia',
        $this->fila($corte, $ausente)->estado_observacion
    );
}

    public function test_sin_importacion_completa_no_se_afirma_ausencia(): void
    {
        $padron = $this->padron('1');
        $this->importacion([], parcial: true);

        $corte = $this->crearMuestra([$padron])->cortes()->first();

        $this->assertSame('sin_referencia', $this->fila($corte, $padron)->estado_observacion);
    }

    public function test_una_importacion_con_cambio_de_total_no_sirve_de_referencia(): void
    {
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario', 'services.institucional.password' => 'secreto']);
        $omitido = $this->padron('99999');
        // Identidades sintéticas; el total informado cambia entre páginas (F1).
        $fila = fn (int $cm) => ['CM' => $cm, 'NUMERO_PADRON' => (string) $cm, 'PADTIPO' => 'COM', 'PERSONA' => 'Persona ficticia',
            'DOCUMENTO' => null, 'TELEFONO' => null, 'EMAIL' => '', 'IMPORTE_DEUDA' => '10', 'TRIBUTOS_DEUDA' => '1',
            'ANIOS_DEUDA' => '2026', 'CONVENIO' => 'NO', 'DEUDA_DESDE' => '2026-01-01', 'ULTIMO_VENCIMIENTO' => '2026-10-01'];
        $pagina = fn (array $filas, int $numero, int $total) => ['data' => $filas, 'meta' => ['total' => $total,
            'current_page' => $numero, 'per_page' => 1000, 'last_page' => (int) ceil($total / 1000), 'has_more' => $numero * 1000 < $total]];
        Http::preventStrayRequests();
        Http::fakeSequence()->push($pagina(array_map($fila, range(1, 1000)), 1, 1001))->push($pagina([$fila(1001), $fila(1002)], 2, 1002));

        $r = app(ImportadorPendientes::class)->importarOrigen('Geo Tributo');

        $this->assertSame(['con_incidencias', true], [$r['estado'], $r['parcial']]);
        $this->assertTrue((bool) DB::table('importaciones_institucionales')->where('id', $r['id'])->value('parcial'));
        $corte = $this->crearMuestra([$omitido])->cortes()->first();
        $this->assertSame('sin_referencia', $this->fila($corte, $omitido)->estado_observacion);
    }

    public function test_el_nivel_es_null_si_las_clasificaciones_discrepan(): void
    {
        $this->assertSame(2, GenerarCorte::nivelUnico([['nivel' => 2], ['nivel' => 2]]));
        $this->assertNull(GenerarCorte::nivelUnico([['nivel' => 1], ['nivel' => 2]]));
        $this->assertNull(GenerarCorte::nivelUnico([['nivel' => 1], ['nivel' => null]]));
        $this->assertNull(GenerarCorte::nivelUnico([['nivel' => null]]));
        $this->assertNull(GenerarCorte::nivelUnico([]));
    }

    public function test_el_comando_es_idempotente_y_omite_archivadas(): void
{
    $activa = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $archivada = $this->crearMuestra([
        $this->padron('2'),
    ]);

    $this->patchJson(
        "/api/muestras/{$archivada->id}/estado",
        ['estado' => 'archivada']
    )->assertOk();

Carbon::setTestNow(
    Carbon::parse(
        '2027-03-31 23:30:00',
        'America/Montevideo'
    )->utc()
);
    $this->artisan('cortes:generar')->assertSuccessful();
    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->procesarJobSeguimiento();

    // Una nueva solicitud tampoco debe duplicar el corte.
    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        0,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->assertSame(
        1,
        $activa->cortes()->where('tipo', 'automatico')->count()
    );

    $this->assertSame(
        0,
        $archivada->cortes()->where('tipo', 'automatico')->count()
    );
}

    public function test_las_muestras_cuatrimestrales_solo_cierran_en_abril_agosto_y_diciembre(): void
{
    $mensual = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $cuatrimestral = $this->crearMuestra([
        $this->padron('2'),
    ]);

    $this->patchJson(
        "/api/muestras/{$cuatrimestral->id}/periodicidad",
        ['periodicidad_meses' => 4]
    )->assertOk()
        ->assertJsonPath('data.periodicidad_meses', 4);

    $this->patchJson(
        "/api/muestras/{$cuatrimestral->id}/periodicidad",
        ['periodicidad_meses' => 2]
    )->assertUnprocessable();

    $meses = [
        '2027-03-31',
        '2027-04-30',
        '2027-07-31',
        '2027-08-31',
        '2027-11-30',
        '2027-12-31',
    ];

    foreach ($meses as $fecha) {
Carbon::setTestNow(
    Carbon::parse(
        $fecha.' 23:30:00',
        'America/Montevideo'
    )->utc()
);
        $this->artisan('cortes:generar')->assertSuccessful();

        // Siempre corresponde el corte mensual.
        $this->procesarJobSeguimiento();

        // Abril, agosto y diciembre.
        if (in_array(substr($fecha, 5, 2), ['04', '08', '12'])) {
            $this->procesarJobSeguimiento();
        }

        $this->assertSame(
            0,
            DB::table('jobs')
                ->where('queue', 'seguimiento')
                ->count()
        );
    }

    $this->assertSame(
        6,
        $mensual->cortes()->where('tipo', 'automatico')->count()
    );

    $this->assertSame(
        ['2027-04-30', '2027-08-31', '2027-12-31'],
        $cuatrimestral->cortes()
            ->where('tipo', 'automatico')
            ->orderBy('fecha_corte')
            ->get()
            ->map(fn ($c) => $c->fecha_corte->format('Y-m-d'))
            ->all()
    );
}

    public function test_el_fallo_de_una_muestra_no_frena_las_demas(): void
{
    $primera = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $segunda = $this->crearMuestra([
        $this->padron('2'),
    ]);

Carbon::setTestNow(
    Carbon::parse(
        '2027-03-31 23:30:00',
        'America/Montevideo'
    )->utc()
);
    $this->artisan('cortes:generar')->assertSuccessful();

    $real = app(GenerarCorte::class);

    $this->partialMock(
        GenerarCorte::class,
        function ($mock) use ($primera, $real) {
            $mock->shouldReceive('generar')
                ->andReturnUsing(
                    function (
    Muestra $muestra,
    string $tipo,
    ?int $usuarioId = null,
    ?string $fechaProgramada = null
) use ($primera, $real) {
                        if ($muestra->is($primera)) {
                            throw new RuntimeException(
                                'Fallo de prueba'
                            );
                        }

                        return $real->generar(
    $muestra,
    $tipo,
    $usuarioId,
    $fechaProgramada
);
                    }
                );
        }
    );

    $this->procesarJobSeguimiento();
    $this->procesarJobSeguimiento();

    $this->assertSame(
        0,
        $primera->cortes()->where('tipo', 'automatico')->count()
    );

    $this->assertSame(
        1,
        $segunda->cortes()->where('tipo', 'automatico')->count()
    );

    $this->assertSame(
        Muestra::GENERACION_FALLIDA,
        $primera->refresh()->estado_generacion_corte
    );

    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $segunda->refresh()->estado_generacion_corte
    );
}

    public function test_no_se_generan_cortes_durante_una_sincronizacion(): void
{
    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);
    Carbon::setTestNow(
    Carbon::parse(
        '2027-03-31 23:30:00',
        'America/Montevideo'
    )->utc()
);

    DB::table('ejecuciones_sincronizacion')->insert([
        'user_id' => auth()->id(),
        'estado' => 'en_curso',
        'origenes' => '{}',
        'mensaje' => 'Prueba',
        'fecha_inicio' => now(),
        'vence_en' => now()->addHour(),
    ]);

    $this->postJson("/api/muestras/{$muestra->id}/cortes")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sincronizacion');

    $this->postJson('/api/muestras', [
        'nombre' => 'X',
        'tipo' => 'individual',
        'padron_ids' => [$this->padron('2')->id],
    ])->assertUnprocessable();

$this->artisan('cortes:generar')
    ->expectsOutput(
        'Sincronización activa. Se reintentará el cierre.'
    )
    ->assertSuccessful();
    $this->assertSame(
        0,
        $muestra->cortes()->where('tipo', 'automatico')->count()
    );

    $this->assertSame(
        0,
        DB::table('jobs')
            ->where('queue', 'seguimiento')
            ->count()
    );
}

    public function test_no_genera_cortes_manuales_en_muestras_archivadas(): void
    {
        $muestra = $this->crearMuestra([$this->padron('1')]);
        $this->patchJson("/api/muestras/{$muestra->id}/estado", ['estado' => 'archivada'])->assertOk();

        $this->postJson("/api/muestras/{$muestra->id}/cortes")->assertUnprocessable();
    }

    public function test_compara_movimientos_transiciones_y_diferencia(): void
    {
        $baja = $this->padron('1', 1000, 20);
        $sube = $this->padron('2', 1000, 20);
        $igual = $this->padron('3', 1000, 20);
        $sale = $this->padron('4', 1000, 20);
        $sinDato = $this->padron('5', 1000, 20);
        $this->importacion(['1' => [], '2' => [], '3' => [], '4' => [], '5' => []]);
        $muestra = $this->crearMuestra([$baja, $sube, $igual, $sale, $sinDato]);
        $a = $muestra->cortes()->first();

        Deuda::where('padron_id', $baja->id)->update(['importe_vencido' => 400]);
        Deuda::where('padron_id', $sube->id)->update(['importe_vencido' => 1500]);
        Deuda::where('padron_id', $sinDato->id)->update(['importe_vencido' => null]);
        Deuda::where('padron_id', $igual->id)->update(['fecha_primera_vencida' => now('America/Montevideo')->subDays(400)->toDateString()]);
        $this->importacion(['1' => [], '2' => [], '3' => [], '5' => []]);
        $b = $this->corteManual($muestra);

        $respuesta = $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$a->id}&hasta={$b->id}")->assertOk();

        $this->assertSame([
            'bajo' => 1, 'subio' => 1, 'sin_cambios' => 1, 'dejo_de_observarse' => 1, 'reaparecio' => 0, 'sin_dato' => 1,
        ], $respuesta->json('movimientos.no_gestionados'));
        $this->assertSame('5000.00', $respuesta->json('desde.indicadores.deuda_informada'));
        $this->assertSame('2900.00', $respuesta->json('hasta.indicadores.deuda_informada'));
        $this->assertSame(3, $respuesta->json('padrones_comparables'));

        $this->assertSame(
            '3000.00',
            $respuesta->json('deuda_comparable_desde')
        );

        $this->assertSame(
            '2900.00',
            $respuesta->json('deuda_comparable_hasta')
        );

        $this->assertSame(
            '-100.00',
            $respuesta->json('diferencia_deuda')
        );
        $this->assertSame(1, $respuesta->json('hasta.indicadores.sin_importe'));
        $this->assertSame(1, $respuesta->json('hasta.indicadores.segmentos.tardia'));
        $this->assertContains(['desde' => 1, 'hasta' => 3, 'padrones' => 1], $respuesta->json('transiciones'));
        $this->assertSame(array_sum(array_column($respuesta->json('transiciones'), 'padrones')), 4, 'El que dejó de observarse queda afuera.');
        $this->assertSame(5, $respuesta->json('detalle.total'));

        $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$a->id}&hasta={$b->id}&movimiento=bajo")
            ->assertOk()->assertJsonPath('detalle.total', 1)->assertJsonPath('detalle.data.0.cm', '1')
            ->assertJsonPath('detalle.data.0.movimiento', 'bajo');

        // Ordenado por variación: primero el que más cambió y los sin dato al final.
        $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$a->id}&hasta={$b->id}&orden=variacion")
            ->assertOk()->assertJsonPath('detalle.data.0.cm', '1')->assertJsonPath('detalle.data.1.cm', '2')
            ->assertJsonPath('detalle.data.4.cm', '5');
    }

    public function test_gestiones_respetan_los_limites_del_periodo(): void
    {
        $gestionado = $this->padron('1', 1000);
        $otro = $this->padron('2', 1000);
        $ajeno = $this->padron('3', 1000);
        Carbon::setTestNow('2027-01-31 12:00:00');

$this->importacion([
    '1' => [],
    '2' => [],
    '3' => [],
]);

$muestra = $this->crearMuestra([$gestionado, $otro]);
        $a = $muestra->cortes()->first();

        Carbon::setTestNow('2027-04-30 12:00:00');

Deuda::where('padron_id', $gestionado->id)
    ->update(['importe_vencido' => 100]);

$this->importacion([
    '1' => [],
    '2' => [],
    '3' => [],
]);

$b = app(GenerarCorte::class)->generar(
    $muestra,
    CorteMuestra::MANUAL
);

        $tipo = TipoAccion::factory()->create(['nombre' => 'Llamada']);
        $accion = fn (Padron $p, string $fecha, bool $respuesta = false) => Accion::factory()->create([
            'deuda_id' => Deuda::where('padron_id', $p->id)->value('id'), 'tipo_accion_id' => $tipo->id,
            'fecha_hora' => $fecha, 'hubo_respuesta' => $respuesta,
        ]);
        $accion($gestionado, '2027-01-31 12:00:00'); // en el límite inferior: pertenece al período anterior
        $accion($gestionado, '2027-02-10 10:00:00', true);
        $accion($gestionado, '2027-04-30 12:00:00'); // en el límite superior: entra
        $accion($gestionado, '2027-04-30 12:00:01');
        $accion($ajeno, '2027-02-10 10:00:00');

        $r = $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$a->id}&hasta={$b->id}")->assertOk();

        $r->assertJsonPath('gestiones.total', 2)->assertJsonPath('gestiones.con_respuesta', 1)->assertJsonPath('gestiones.padrones', 1)
            ->assertJsonPath('gestiones.por_tipo.0.nombre', 'Llamada')
            ->assertJsonMissingPath('cobros')
            ->assertJsonPath('movimientos.gestionados.bajo', 1)->assertJsonPath('movimientos.no_gestionados.sin_cambios', 1)
            ->assertJsonPath('efectividad.0.nombre', 'Llamada')->assertJsonPath('efectividad.0.padrones', 1)
            ->assertJsonPath('efectividad.0.bajo', 1)->assertJsonPath('efectividad.0.variacion_deuda', '-900.00');
    }

    public function test_valida_los_cortes_de_la_comparacion(): void
    {
        $muestra = $this->crearMuestra([$this->padron('1')]);
        $a = $muestra->cortes()->first();
        $b = $this->corteManual($muestra);
        $ajeno = $this->crearMuestra([$this->padron('2')])->cortes()->first();
        $base = "/api/muestras/{$muestra->id}/comparacion";

        $this->getJson("$base?desde={$a->id}&hasta={$ajeno->id}")->assertUnprocessable();
        $this->getJson("$base?desde={$b->id}&hasta={$a->id}")->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->getJson("$base?desde={$a->id}&hasta={$a->id}")->assertUnprocessable();
        $this->getJson("$base?desde={$a->id}&hasta={$b->id}&movimiento=otro")->assertUnprocessable();
    }

    public function test_avisa_si_cambiaron_las_reglas_o_no_hubo_datos_nuevos(): void
    {
        $padron = $this->padron('1');
        $this->importacion(['1' => []]);
        $muestra = $this->crearMuestra([$padron]);
        $a = $muestra->cortes()->first();
        $b = $this->corteManual($muestra);
        $base = "/api/muestras/{$muestra->id}/comparacion?desde={$a->id}";

        $this->assertCount(1, $this->getJson("$base&hasta={$b->id}")->json('avisos'), 'Misma importación.');

        DB::table('configuraciones_mora')->update(['version' => 99]);
        $this->importacion(['1' => []]);
        $c = $this->corteManual($muestra);

        $avisos = $this->getJson("$base&hasta={$c->id}")->json('avisos');
        $this->assertCount(1, $avisos);
        $this->assertStringContainsString('reglas de mora', $avisos[0]);
    }

    public function test_registra_en_auditoria_sin_datos_personales(): void
    {
        $muestra = $this->crearMuestra([$this->padron('1')]);
        $this->patchJson("/api/muestras/{$muestra->id}/estado", ['estado' => 'archivada'])->assertOk();

        $this->assertTrue(Auditoria::where('entidad', 'muestras')->where('entidad_id', $muestra->id)->where('tipo_operacion', 'CREAR')->exists());
        $this->assertTrue(Auditoria::where('entidad', 'muestras')->where('entidad_id', $muestra->id)->where('tipo_operacion', 'ACTUALIZAR')->exists());
        $corte = Auditoria::where('entidad', 'cortes_muestra')->first();
        $this->assertEqualsCanonicalizing(['muestra_id' => $muestra->id, 'tipo' => 'manual', 'padrones' => 1], $corte->valores_despues);
        $this->assertEqualsCanonicalizing(['muestra_id', 'tipo', 'padrones'], array_keys($corte->valores_despues));
    }

    public function test_programa_el_comando_cada_cinco_minutos(): void
{
    $evento = collect(app(Schedule::class)->events())
        ->first(
            fn ($e) => str_contains(
                $e->command ?? '',
                'cortes:generar'
            )
        );

    $this->assertNotNull($evento);

    $debeCorrer = function (string $utc) use ($evento) {
        Carbon::setTestNow($utc);

        return $evento->isDue($this->app)
            && $evento->filtersPass($this->app);
    };

    $this->assertTrue(
        $debeCorrer('2026-12-01 02:30:00')
    );

    $this->assertTrue(
        $debeCorrer('2026-12-01 02:35:00')
    );

    $this->assertFalse(
        $debeCorrer('2026-12-01 02:31:00')
    );

    $this->assertTrue(
        $debeCorrer('2026-11-30 02:30:00')
    );

    $this->assertTrue(
        $debeCorrer('2027-03-01 02:30:00')
    );
}
private function fijarHoraLocal(string $fecha): void
{
    Carbon::setTestNow(
        Carbon::parse(
            $fecha,
            'America/Montevideo'
        )->utc()
    );
}

private function iniciarSincronizacionPrueba(): int
{
    return DB::table('ejecuciones_sincronizacion')
        ->insertGetId([
            'user_id' => auth()->id(),
            'estado' => 'en_curso',
            'origenes' => '{}',
            'mensaje' => 'Sincronización de prueba',
            'fecha_inicio' => now(),
            'vence_en' => now()->addHour(),
        ]);
}
public function test_recupera_cierre_despues_de_sincronizacion(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $padron = $this->padron('1', 1000);

    $this->importacion(['1' => []]);

    $muestra = $this->crearMuestra([$padron]);

    $this->fijarHoraLocal('2027-03-31 23:30:00');

    $sincronizacion = $this->iniciarSincronizacionPrueba();

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        0,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->fijarHoraLocal('2027-04-01 00:30:00');

    DB::table('ejecuciones_sincronizacion')
        ->where('id', $sincronizacion)
        ->delete();

    Deuda::where('padron_id', $padron->id)
        ->update(['importe_vencido' => 700]);

    $this->importacion(['1' => []]);

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->procesarJobSeguimiento();

    $corte = $muestra->cortes()
        ->where('tipo', CorteMuestra::AUTOMATICO)
        ->sole();

    $this->assertSame(
        '2027-03-31',
        $corte->fecha_programada->toDateString()
    );

    $this->assertSame(
        '2027-04-01',
        $corte->fecha_corte->toDateString()
    );

    $this->assertSame(
        '700.00',
        $this->fila($corte, $padron)->importe_vencido
    );

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        0,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->assertSame(
        1,
        $muestra->cortes()
            ->where('tipo', CorteMuestra::AUTOMATICO)
            ->count()
    );
}
public function test_job_automatico_puede_ejecutarse_al_dia_siguiente(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->fijarHoraLocal('2027-03-31 23:55:00');

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->fijarHoraLocal('2027-04-01 00:05:00');

    $this->procesarJobSeguimiento();

    $corte = $muestra->cortes()
        ->where('tipo', CorteMuestra::AUTOMATICO)
        ->sole();

    $this->assertSame(
        '2027-03-31',
        $corte->fecha_programada->toDateString()
    );

    $this->assertSame(
        '2027-04-01',
        $corte->fecha_corte->toDateString()
    );

    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $muestra->refresh()->estado_generacion_corte
    );
}
public function test_job_automatico_rechaza_ventana_vencida(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->fijarHoraLocal('2027-03-31 23:30:00');

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->fijarHoraLocal('2027-04-02 10:00:00');

    $this->procesarJobSeguimiento();

    $this->assertSame(
        0,
        $muestra->cortes()
            ->where('tipo', CorteMuestra::AUTOMATICO)
            ->count()
    );

    $this->assertSame(
        Muestra::GENERACION_FALLIDA,
        $muestra->refresh()->estado_generacion_corte
    );

    $this->assertNotEmpty(
        $muestra->error_generacion_corte
    );
}
public function test_no_genera_cierre_anterior_a_la_muestra(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $anterior = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->fijarHoraLocal('2027-04-01 10:00:00');

    $nueva = $this->crearMuestra([
        $this->padron('2'),
    ]);

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->procesarJobSeguimiento();

    $this->assertSame(
        1,
        $anterior->cortes()
            ->where('tipo', CorteMuestra::AUTOMATICO)
            ->count()
    );

    $this->assertSame(
        0,
        $nueva->cortes()
            ->where('tipo', CorteMuestra::AUTOMATICO)
            ->count()
    );

    $this->assertSame(1, $nueva->cortes()->count());
}
public function test_recupera_cierre_cuatrimestral(): void
{
    $this->fijarHoraLocal('2027-04-29 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->patchJson(
        "/api/muestras/{$muestra->id}/periodicidad",
        ['periodicidad_meses' => 4]
    )->assertOk();

    $this->fijarHoraLocal('2027-05-01 10:00:00');

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->procesarJobSeguimiento();

    $corte = $muestra->cortes()
        ->where('tipo', CorteMuestra::AUTOMATICO)
        ->sole();

    $this->assertSame(
        '2027-04-30',
        $corte->fecha_programada->toDateString()
    );

    $this->assertSame(
        '2027-05-01',
        $corte->fecha_corte->toDateString()
    );
}
public function test_recupera_cierre_de_muestra_historica(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $muestra->update([
        'capturada_en' => null,
    ]);

    $this->fijarHoraLocal('2027-04-01 10:00:00');

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->procesarJobSeguimiento();

    $corte = $muestra->cortes()
        ->where('tipo', CorteMuestra::AUTOMATICO)
        ->sole();

    $this->assertSame(
        '2027-03-31',
        $corte->fecha_programada->toDateString()
    );
}
public function test_reintenta_corte_si_comienza_una_sincronizacion(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->fijarHoraLocal('2027-03-31 23:30:00');

    $this->artisan('cortes:generar')->assertSuccessful();

    $sincronizacion = $this->iniciarSincronizacionPrueba();

    $this->procesarJobSeguimiento();

    $this->assertSame(
        0,
        $muestra->cortes()
            ->where('tipo', CorteMuestra::AUTOMATICO)
            ->count()
    );

    DB::table('ejecuciones_sincronizacion')
        ->where('id', $sincronizacion)
        ->delete();

    $this->fijarHoraLocal('2027-04-01 00:15:00');

    $this->artisan('cortes:generar')->assertSuccessful();

    $this->assertSame(
        1,
        DB::table('jobs')->where('queue', 'seguimiento')->count()
    );

    $this->procesarJobSeguimiento();

    $this->assertSame(
        1,
        $muestra->cortes()
            ->where('tipo', CorteMuestra::AUTOMATICO)
            ->count()
    );

    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $muestra->refresh()->estado_generacion_corte
    );
}
public function test_no_permite_modificar_muestra_con_corte_pendiente(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->fijarHoraLocal('2027-03-31 23:30:00');

    $this->artisan('cortes:generar')
        ->assertSuccessful();

    $this->assertSame(
        Muestra::GENERACION_PENDIENTE,
        $muestra->refresh()->estado_generacion_corte
    );

    $this->patchJson(
        "/api/muestras/{$muestra->id}/periodicidad",
        ['periodicidad_meses' => 4]
    )->assertUnprocessable()
        ->assertJsonValidationErrors('muestra');

    $this->patchJson(
        "/api/muestras/{$muestra->id}/estado",
        ['estado' => 'archivada']
    )->assertUnprocessable()
        ->assertJsonValidationErrors('muestra');

    $muestra->refresh();

    $this->assertSame('activa', $muestra->estado);
    $this->assertSame(1, $muestra->periodicidad_meses);

    $this->procesarJobSeguimiento();

    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $muestra->refresh()->estado_generacion_corte
    );
}
public function test_no_permite_modificar_muestra_con_corte_procesando(): void
{
    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $muestra->update([
        'estado_generacion_corte' =>
            Muestra::GENERACION_PROCESANDO,
    ]);

    $this->patchJson(
        "/api/muestras/{$muestra->id}/periodicidad",
        ['periodicidad_meses' => 4]
    )->assertUnprocessable()
        ->assertJsonValidationErrors('muestra');

    $this->patchJson(
        "/api/muestras/{$muestra->id}/estado",
        ['estado' => 'archivada']
    )->assertUnprocessable()
        ->assertJsonValidationErrors('muestra');

    $muestra->refresh();

    $this->assertSame('activa', $muestra->estado);
    $this->assertSame(1, $muestra->periodicidad_meses);
}

public function test_no_permite_modificar_muestra_en_generacion(): void
{
    $padron = $this->padron('1');

    $id = $this->postJson('/api/muestras', [
        'nombre' => 'Muestra pendiente',
        'tipo' => 'individual',
        'padron_ids' => [$padron->id],
    ])->assertStatus(202)->json('data.id');

    $muestra = Muestra::findOrFail($id);

    $this->assertSame(
        Muestra::GENERACION_PENDIENTE,
        $muestra->estado_generacion
    );

    $this->patchJson(
        "/api/muestras/{$id}/periodicidad",
        ['periodicidad_meses' => 4]
    )->assertUnprocessable()
        ->assertJsonValidationErrors('muestra');

    $this->patchJson(
        "/api/muestras/{$id}/estado",
        ['estado' => 'archivada']
    )->assertUnprocessable()
        ->assertJsonValidationErrors('muestra');

    $this->procesarJobSeguimiento();

    $this->assertSame(
        Muestra::GENERACION_COMPLETADA,
        $muestra->refresh()->estado_generacion
    );
}
public function test_permite_modificar_muestra_disponible(): void
{
    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->patchJson(
        "/api/muestras/{$muestra->id}/periodicidad",
        ['periodicidad_meses' => 4]
    )->assertOk();

    $this->assertSame(
        4,
        $muestra->refresh()->periodicidad_meses
    );

    $this->patchJson(
        "/api/muestras/{$muestra->id}/estado",
        ['estado' => 'archivada']
    )->assertOk();

    $this->assertSame(
        'archivada',
        $muestra->refresh()->estado
    );

    $this->patchJson(
        "/api/muestras/{$muestra->id}/estado",
        ['estado' => 'activa']
    )->assertOk();

    $this->assertSame(
        'activa',
        $muestra->refresh()->estado
    );
}
public function test_api_diferencia_fecha_programada_y_fecha_real(): void
{
    $this->fijarHoraLocal('2027-03-30 10:00:00');

    $muestra = $this->crearMuestra([
        $this->padron('1'),
    ]);

    $this->fijarHoraLocal('2027-04-01 10:00:00');

    $this->artisan('cortes:generar')
        ->assertSuccessful();

    $this->procesarJobSeguimiento();

    $respuesta = $this->getJson(
        "/api/muestras/{$muestra->id}/cortes"
    )->assertOk();

    $cortes = collect($respuesta->json('data'));

    $automatico = $cortes->firstWhere(
        'tipo',
        'automatico'
    );

    $manual = $cortes->firstWhere(
        'tipo',
        'manual'
    );

    $this->assertNotNull($automatico);
    $this->assertNotNull($manual);

    $this->assertArrayHasKey(
        'fecha_programada',
        $automatico
    );

    $this->assertSame(
        '2027-03-31',
        $automatico['fecha_programada']
    );

    $this->assertSame(
        '2027-04-01',
        $automatico['fecha_corte']
    );

    $this->assertArrayHasKey(
        'fecha_programada',
        $manual
    );

    $this->assertNull(
        $manual['fecha_programada']
    );
}


}
