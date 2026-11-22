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

    private function crearMuestra(array $padrones): Muestra
    {
        $id = $this->postJson('/api/muestras', [
            'nombre' => 'Muestra', 'tipo' => 'individual', 'padron_ids' => array_map(fn ($p) => $p->id, $padrones),
        ])->assertCreated()->json('data.id');

        return Muestra::findOrFail($id);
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

    public function test_la_muestra_por_rango_deja_integrantes_fijos(): void
    {
        $dentro = $this->padron('1', dias: 30);
        $this->padron('2', dias: 400);
        $desde = now('America/Montevideo')->subDays(60)->toDateString();
        $hasta = now('America/Montevideo')->toDateString();

        $this->getJson("/api/muestras/previsualizar?desde=$desde&hasta=$hasta")->assertOk()->assertJsonPath('padrones', 1);

        $id = $this->postJson('/api/muestras', ['nombre' => 'Rango', 'tipo' => 'rango', 'desde' => $desde, 'hasta' => $hasta])
            ->assertCreated()->assertJsonPath('data.padrones_count', 1)->json('data.id');
        $muestra = Muestra::findOrFail($id);
        $this->assertSame($desde, $muestra->criterio['desde']);

        $this->padron('3', dias: 10);
        $corte = $this->corteManual($muestra);

        $this->assertSame([$dentro->id], DB::table('corte_padrones')->where('corte_id', $corte->id)->pluck('padron_id')->all());
    }

    public function test_rechaza_un_rango_sin_padrones(): void
    {
        $this->postJson('/api/muestras', ['nombre' => 'Rango', 'tipo' => 'rango', 'desde' => '2000-01-01', 'hasta' => '2000-01-02'])
            ->assertUnprocessable()->assertJsonValidationErrors('desde');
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
        // Posterior pero no utilizable: no debe tomarse como referencia.
        $this->importacion([], parcial: true, estado: 'cancelada');
        $this->importacion([], estado: 'error');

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
        $activa = $this->crearMuestra([$this->padron('1')]);
        $archivada = $this->crearMuestra([$this->padron('2')]);
        $this->patchJson("/api/muestras/{$archivada->id}/estado", ['estado' => 'archivada'])->assertOk();

        $this->artisan('cortes:generar')->assertSuccessful();
        $this->artisan('cortes:generar')->assertSuccessful();

        $this->assertSame(1, $activa->cortes()->where('tipo', 'automatico')->count());
        $this->assertSame(0, $archivada->cortes()->where('tipo', 'automatico')->count());
    }

    public function test_las_muestras_cuatrimestrales_solo_cierran_en_abril_agosto_y_diciembre(): void
    {
        $mensual = $this->crearMuestra([$this->padron('1')]);
        $cuatrimestral = $this->crearMuestra([$this->padron('2')]);
        $this->patchJson("/api/muestras/{$cuatrimestral->id}/periodicidad", ['periodicidad_meses' => 4])
            ->assertOk()->assertJsonPath('data.periodicidad_meses', 4);
        $this->patchJson("/api/muestras/{$cuatrimestral->id}/periodicidad", ['periodicidad_meses' => 2])->assertUnprocessable();

        Carbon::setTestNow('2027-03-31 15:00:00');
        $this->artisan('cortes:generar')->assertSuccessful();
        Carbon::setTestNow('2027-04-30 15:00:00');
        $this->artisan('cortes:generar')->assertSuccessful();

        $this->assertSame(2, $mensual->cortes()->where('tipo', 'automatico')->count());
        $this->assertSame(['2027-04-30'], $cuatrimestral->cortes()->where('tipo', 'automatico')->get()->map(fn ($c) => $c->fecha_corte->format('Y-m-d'))->all());
    }

    public function test_el_fallo_de_una_muestra_no_frena_las_demas(): void
    {
        $primera = $this->crearMuestra([$this->padron('1')]);
        $segunda = $this->crearMuestra([$this->padron('2')]);
        $real = app(GenerarCorte::class);
        $this->mock(GenerarCorte::class, function ($mock) use ($primera, $real) {
            $mock->shouldReceive('generar')->andReturnUsing(function (Muestra $muestra, string $tipo) use ($primera, $real) {
                if ($muestra->is($primera)) {
                    throw new RuntimeException('Fallo de prueba');
                }

                return $real->generar($muestra, $tipo);
            });
        });

        $this->artisan('cortes:generar')->assertFailed();

        $this->assertSame(0, $primera->cortes()->where('tipo', 'automatico')->count());
        $this->assertSame(1, $segunda->cortes()->where('tipo', 'automatico')->count());
    }

    public function test_el_corte_automatico_marca_la_sincronizacion_y_el_manual_se_rechaza(): void
    {
        $muestra = $this->crearMuestra([$this->padron('1')]);
        DB::table('ejecuciones_sincronizacion')->insert([
            'user_id' => auth()->id(), 'estado' => 'en_curso', 'origenes' => '{}', 'mensaje' => 'Prueba',
            'fecha_inicio' => now(), 'vence_en' => now()->addHour(),
        ]);

        $this->postJson("/api/muestras/{$muestra->id}/cortes")->assertUnprocessable()->assertJsonValidationErrors('sincronizacion');
        $this->postJson('/api/muestras', ['nombre' => 'X', 'tipo' => 'individual', 'padron_ids' => [$this->padron('2')->id]])->assertUnprocessable();

        $this->artisan('cortes:generar')->assertSuccessful();
        $this->assertTrue($muestra->cortes()->where('tipo', 'automatico')->first()->sincronizacion_en_curso);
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
        $this->assertSame('-2100.00', $respuesta->json('diferencia_deuda'));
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

    public function test_gestiones_y_cobros_respetan_los_limites_del_periodo(): void
    {
        $gestionado = $this->padron('1', 1000);
        $otro = $this->padron('2', 1000);
        $ajeno = $this->padron('3', 1000);
        Carbon::setTestNow('2027-01-31 12:00:00');
        $muestra = $this->crearMuestra([$gestionado, $otro]);
        $a = $muestra->cortes()->first();

        Carbon::setTestNow('2027-04-30 12:00:00');
        Deuda::where('padron_id', $gestionado->id)->update(['importe_vencido' => 100]);
        $b = app(GenerarCorte::class)->generar($muestra, CorteMuestra::MANUAL);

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

        $cobro = fn (Padron $p, string $fecha, string $numero) => DB::table('cobros_informados')->insert([
            'fuente_id' => $this->fuente->id, 'cm' => $p->cm, 'numero_cobro' => $numero, 'fecha_cobro' => $fecha,
            'importe_informado' => 300, 'padron_id' => $p->id, 'primera_consulta_en' => now(), 'ultima_consulta_en' => now(),
        ]);
        $cobro($gestionado, '2027-01-31', 'A');
        $cobro($gestionado, '2027-03-01', 'B');
        $cobro($otro, '2027-04-30', 'C');
        $cobro($ajeno, '2027-03-01', 'D');

        $r = $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$a->id}&hasta={$b->id}")->assertOk();

        $r->assertJsonPath('gestiones.total', 2)->assertJsonPath('gestiones.con_respuesta', 1)->assertJsonPath('gestiones.padrones', 1)
            ->assertJsonPath('gestiones.por_tipo.0.nombre', 'Llamada')
            ->assertJsonPath('cobros.total', 2)->assertJsonPath('cobros.padrones', 2)->assertJsonPath('cobros.importe_informado', '600.00')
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

    public function test_programa_el_corte_solo_el_ultimo_dia_del_mes_en_montevideo(): void
    {
        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'cortes:generar'));
        $this->assertNotNull($evento);

        $debeCorrer = function (string $utc) use ($evento) {
            Carbon::setTestNow($utc);

            return $evento->isDue($this->app) && $evento->filtersPass($this->app);
        };

        // 30/11 23:30 en Montevideo son las 02:30 del 01/12 en UTC.
        $this->assertTrue($debeCorrer('2026-12-01 02:30:00'));
        $this->assertFalse($debeCorrer('2026-11-30 02:30:00'), '29/11 en Montevideo.');
        $this->assertFalse($debeCorrer('2026-12-01 02:31:00'));
        $this->assertTrue($debeCorrer('2027-03-01 02:30:00'), 'Febrero, 28/02 en Montevideo.');
    }
}
