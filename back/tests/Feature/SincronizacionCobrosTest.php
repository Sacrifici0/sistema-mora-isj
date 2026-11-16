<?php

namespace Tests\Feature;

use App\Events\AvanceCobros;
use App\Integrations\Institucional\ImportadorCobros;
use App\Integrations\Institucional\VersionesPendiente;
use App\Jobs\SincronizarDiaCobros;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Padron;
use App\Services\Sincronizacion\EjecucionesCobros;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SincronizacionCobrosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
        Event::fake([AvanceCobros::class]);
    }

    private function iniciar(array $datos = []): int
    {
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario);

        return $this->postJson('/api/sincronizacion/cobros', array_replace([
            'modo' => 'manual', 'origen' => 'ambos', 'desde' => '2026-10-25', 'hasta' => '2026-10-26',
        ], $datos))->assertStatus(202)->json('ejecucion.id');
    }

    private function pagina(array $filas = []): array
    {
        return ['data' => $filas, 'meta' => ['total' => count($filas), 'current_page' => 1,
            'per_page' => 1000, 'last_page' => count($filas) ? 1 : 0, 'has_more' => false]];
    }

    private function ejecutar(int $id, int $indice): void
    {
        (new SincronizarDiaCobros($id, $indice))->handle(app(ImportadorCobros::class), app(EjecucionesCobros::class));
    }

    private function cargaPrueba(array $deudas): int
    {
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $id = DB::table('ejecuciones_sincronizacion')->insertGetId([
            'user_id' => $usuario->id, 'estado' => 'ok', 'parcial' => true, 'limite_por_origen' => 10,
            'origenes' => '{}', 'mensaje' => 'Carga de prueba finalizada.', 'fecha_inicio' => now(),
            'fecha_fin' => now(), 'vence_en' => now(),
        ]);
        $importaciones = [];
        $posiciones = [];
        foreach ($deudas as $deuda) {
            $fuente = $deuda->fuente_id;
            $importaciones[$fuente] ??= DB::table('importaciones_institucionales')->insertGetId([
                'fuente_id' => $fuente, 'ejecucion_id' => $id, 'endpoint' => 'facturas/pendientes',
                'estado' => 'ok', 'parcial' => true, 'limite' => 10, 'fecha_inicio' => now(), 'fecha_fin' => now(),
            ]);
            $posiciones[$fuente] = ($posiciones[$fuente] ?? 0) + 1;
            DB::table('observaciones_institucionales')->insert([
                'importacion_id' => $importaciones[$fuente], 'posicion' => $posiciones[$fuente],
                'cm' => $deuda->padron->cm, 'padron_id' => $deuda->padron_id, 'deuda_id' => $deuda->id,
                'resultado' => 'creadas', 'incidencias' => '[]',
                'version_id' => VersionesPendiente::guardar($fuente, 'facturas/pendientes', $deuda->padron->cm, json_encode([
                    'CM' => $deuda->padron->cm, 'NUMERO_PADRON' => $deuda->padron->numero_padron,
                    'DEUDA_DESDE' => $deuda->fecha_primera_vencida->toDateString(),
                ])),
            ]);
        }

        return $id;
    }

    public function test_cartera_consulta_por_origen_cm_padron_y_primer_vencimiento_sin_modificar_deuda(): void
    {
        Queue::fake();
        $deudas = [];
        foreach (['GeoPagos', 'SUCIVE'] as $origen) {
            $fuente = Fuente::factory()->create(['nombre' => $origen]);
            $padron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '1025', 'numero_padron' => '100020']);
            $deudas[] = Deuda::factory()->create(['padron_id' => $padron->id, 'fuente_id' => $fuente->id,
                'fecha_primera_vencida' => '2020-12-30', 'importe_vencido' => '52688.71', 'actualizado_institucional_en' => now()]);
        }
        $carga = $this->cargaPrueba($deudas);
        // Otra carga y otros padrones no deben ampliar la consulta seleccionada.
        $otroPadron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '9999']);
        $otraDeuda = Deuda::factory()->create(['padron_id' => $otroPadron->id, 'fuente_id' => $fuente->id,
            'fecha_primera_vencida' => '2021-01-01', 'actualizado_institucional_en' => now()]);
        $otraCarga = $this->cargaPrueba([$otraDeuda]);
        $originales = array_map(fn ($deuda) => $deuda->fresh()->getRawOriginal(), $deudas);
        Http::fake(function ($r) {
            $this->assertSame('1025', $r['cm']);
            $this->assertSame('100020', $r['numero_padron']);
            $this->assertSame('2020-12-30', $r['fecha_desde']);
            $this->assertSame('2026-10-28', $r['fecha_hasta']);

            return Http::response($this->pagina([
                ['CM' => 1025, 'NUMERO_PADRON' => '100020', 'NUMERO_COBRO' => 55, 'FECHA_COBRO' => '2026-10-27', 'IMPORTE_TOTAL' => '10.25'],
            ]));
        });
        for ($intento = 0; $intento < 2; $intento++) {
            $id = $this->iniciar(['modo' => 'cartera', 'carga_prueba_id' => $carga]);
            $this->getJson('/api/sincronizacion/cobros')->assertOk()->assertJsonPath('carga_prueba_id', $otraCarga);
            $this->assertCount(2, app(EjecucionesCobros::class)->obtener($id)['tareas']);
            $this->ejecutar($id, 0);
            $this->ejecutar($id, 1);
            $this->assertSame('ok', app(EjecucionesCobros::class)->obtener($id)['estado']);
            $this->assertDatabaseCount('cobros_informados', 2);
        }
        Http::assertSentCount(4);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/sucive/facturas/canceladas?'));
        foreach ($deudas as $indice => $deuda) {
            $this->assertSame($originales[$indice], $deuda->fresh()->getRawOriginal());
        }
        $this->assertNull(app(EjecucionesCobros::class)->cobertura()[0]['desde']);
        $this->assertDatabaseHas('importaciones_cobros', ['fecha_desde' => '2020-12-30', 'provisional' => true]);
    }

    public function test_cartera_vacia_no_hace_consultas_generales(): void
    {
        Queue::fake();
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario)->postJson('/api/sincronizacion/cobros', ['modo' => 'cartera', 'origen' => 'ambos'])
            ->assertUnprocessable();
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_recuperacion_y_reintento_de_cartera_conservan_filtros_de_cada_padron(): void
    {
        Queue::fake();
        $fuente = Fuente::factory()->create(['nombre' => 'GeoPagos']);
        $deudas = [];
        foreach (['123', '456'] as $cm) {
            $padron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => $cm, 'numero_padron' => $cm]);
            $deudas[] = Deuda::factory()->create(['padron_id' => $padron->id, 'fuente_id' => $fuente->id,
                'fecha_primera_vencida' => '2020-12-30', 'actualizado_institucional_en' => now()]);
        }
        $carga = $this->cargaPrueba($deudas);
        $id = $this->iniciar(['modo' => 'cartera', 'origen' => 'GeoPagos', 'carga_prueba_id' => $carga]);
        Http::fake(['*' => Http::response($this->pagina([
            ['CM' => 999, 'NUMERO_COBRO' => 55, 'FECHA_COBRO' => '2026-10-25', 'IMPORTE_TOTAL' => '10.00'],
        ]))]);
        $this->ejecutar($id, 0);
        $this->assertDatabaseCount('cobros_informados', 0);
        DB::table('ejecuciones_cobros')->where('id', $id)->update(['vence_en' => now()->subMinute()]);
        app(EjecucionesCobros::class)->recuperarInterrumpidas();
        $tareas = app(EjecucionesCobros::class)->obtener($id)['tareas'];
        $this->assertSame(1, $tareas[0]['resumen']['rechazadas']);
        $this->assertNull($tareas[1]['importacion_id']);
        $this->postJson('/api/sincronizacion/cobros', ['modo' => 'reintentar', 'ejecucion_id' => $id])
            ->assertStatus(202)->assertJsonCount(2, 'ejecucion.tareas')
            ->assertJsonPath('ejecucion.tareas.0.filtros.cm', '123')
            ->assertJsonPath('ejecucion.tareas.1.filtros.cm', '456')
            ->assertJsonPath('ejecucion.tareas.1.carga_prueba_id', $carga)
            ->assertJsonPath('ejecucion.tareas.1.desde', '2020-12-30');
    }

    public function test_cobros_de_prueba_rechazan_cargas_completas_activas_y_antiguas_de_mil(): void
    {
        Queue::fake();
        $carga = $this->cargaPrueba([]);
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario);
        foreach ([['limite_por_origen' => null, 'parcial' => false, 'estado' => 'ok'],
            ['limite_por_origen' => 1000, 'parcial' => true, 'estado' => 'ok'],
            ['limite_por_origen' => 10, 'parcial' => true, 'estado' => 'en_curso']] as $cambio) {
            DB::table('ejecuciones_sincronizacion')->where('id', $carga)->update($cambio);
            $this->postJson('/api/sincronizacion/cobros', ['modo' => 'cartera', 'origen' => 'ambos', 'carga_prueba_id' => $carga])
                ->assertUnprocessable()->assertJsonValidationErrors('carga_prueba_id');
            $this->getJson('/api/sincronizacion/cobros')->assertOk()->assertJsonPath('carga_prueba_id', null);
        }
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_inicio_atomico_cola_real_progreso_privado_y_recuperacion_http(): void
    {
        Http::fake(['*' => Http::response($this->pagina())]);
        $id = $this->iniciar();
        Http::assertNothingSent();
        $this->assertDatabaseCount('jobs', 1);
        $this->postJson('/api/sincronizacion/cobros', ['modo' => 'manual', 'origen' => 'GeoPagos', 'desde' => '2026-10-25', 'hasta' => '2026-10-26'])->assertStatus(409);
        foreach ([0, 1] as $indice) {
            $this->artisan('queue:work', ['connection' => 'institucional', '--queue' => 'institucional', '--once' => true, '--tries' => 1])->assertSuccessful();
        }
        $this->assertDatabaseCount('jobs', 0);
        $this->getJson('/api/sincronizacion/cobros')->assertOk()->assertJsonPath('historial.0.estado', 'ok')
            ->assertJsonPath('historial.0.tareas.0.estado', 'ok')->assertJsonPath('historial.0.tareas.1.estado', 'ok')
            ->assertJsonPath('cobertura.0.hasta_exclusivo', '2026-10-26');
        $eventos = Event::dispatched(AvanceCobros::class)->map(fn ($args) => $args[0]);
        $versiones = $eventos->map(fn ($e) => $e->ejecucion['version'])->all();
        $this->assertSame(range(1, count($versiones)), $versiones);
        $this->assertSame('private-sincronizacion', $eventos->last()->broadcastOn()[0]->name);
        $this->assertSame('cobros.actualizados', $eventos->last()->broadcastAs());
        $this->assertSame(2, DB::table('auditorias')->where('entidad', 'ejecucion_cobros')->where('entidad_id', $id)->count());
        $this->ejecutar($id, 0);
        Http::assertSentCount(2);
    }

    public function test_aceptacion_importacion_encolada_detalles_y_reimportacion_conservan_deudas(): void
    {
        $fuente = Fuente::factory()->create(['nombre' => 'GeoPagos']);
        $padron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '123']);
        $deuda = Deuda::factory()->vencida()->create(['padron_id' => $padron->id]);
        $original = $deuda->fresh()->getRawOriginal();
        Http::fake(['*' => Http::response($this->pagina([
            ['CM' => '000123', 'NUMERO_COBRO' => '9223372036854775807',
                'FECHA_COBRO' => '2026-10-25', 'IMPORTE_TOTAL' => '9007199254740993.12'],
        ]))]);
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar', 'ver_cartera');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario);
        $identificador = null;
        for ($intento = 0; $intento < 2; $intento++) {
            $this->postJson('/api/sincronizacion/cobros', [
                'modo' => 'manual', 'origen' => 'GeoPagos', 'desde' => '2026-10-25', 'hasta' => '2026-10-26',
            ])->assertStatus(202);
            $this->artisan('queue:work', ['connection' => 'institucional', '--queue' => 'institucional', '--once' => true, '--tries' => 1])->assertSuccessful();
            $this->getJson('/api/sincronizacion/cobros')->assertOk()
                ->assertJsonPath('historial.0.estado', 'ok')
                ->assertJsonPath('historial.0.tareas.0.resumen.'.($intento === 0 ? 'creadas' : 'sin_cambios'), 1);
            $respuesta = $this->getJson("/api/padrones/{$padron->id}/cobros")->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.importe_informado', '9007199254740993.12')
                ->assertJsonPath('data.0.vinculacion_pendiente', false);
            $identificador ??= $respuesta->json('data.0.id');
            $this->assertSame($identificador, $respuesta->json('data.0.id'));
            $this->getJson("/api/cartera/{$deuda->id}")->assertOk();
            $this->getJson("/api/contribuyentes/{$padron->contribuyente_id}")->assertOk()
                ->assertJsonPath('data.padrones.0.id', $padron->id);
            $this->assertSame($original, $deuda->fresh()->getRawOriginal());
            $this->assertDatabaseCount('cobros_informados', 1);
        }
        $this->assertDatabaseCount('observaciones_cobros', 2);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_permisos_fechas_y_cuenta_revocada(): void
    {
        $this->getJson('/api/sincronizacion/cobros')->assertUnauthorized();
        $this->actingAs($this->usuarioCon('ver_cartera'))->getJson('/api/sincronizacion/cobros')->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))->postJson('/api/sincronizacion/cobros', [])->assertForbidden();
        Queue::fake();
        $id = $this->iniciar();
        $this->postJson('/api/sincronizacion/cobros', ['modo' => 'manual', 'origen' => 'ambos', 'desde' => '2026-02-30', 'hasta' => '2026-10-26'])->assertUnprocessable();
        $this->postJson('/api/sincronizacion/cobros', ['modo' => 'manual', 'origen' => 'ambos', 'desde' => '2024-01-01', 'hasta' => '2026-10-26'])->assertUnprocessable();
        $this->postJson('/api/sincronizacion/cobros', ['modo' => 'actualizar', 'origen' => 'ambos', 'dias_reconsulta' => 31])->assertUnprocessable();
        auth()->user()->forceFill(['estado' => 'inactivo'])->save();
        $this->getJson('/api/sincronizacion/cobros')->assertForbidden();
        $this->getJson("/api/sincronizacion/cobros/{$id}/incidencias")->assertForbidden();
        $this->ejecutar($id, 0);
        $this->assertDatabaseHas('ejecuciones_cobros', ['id' => $id, 'estado' => 'error']);
        Http::assertNothingSent();
    }

    public function test_recuperar_corte_conserva_dia_confirmado_y_reintenta_solo_faltantes(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response($this->pagina())]);
        $id = $this->iniciar();
        $servicio = app(EjecucionesCobros::class);
        $servicio->comenzar($id, 0);
        // El importador confirmó el día, pero el trabajo murió antes de publicar el resultado.
        app(ImportadorCobros::class)->importar('2026-10-25', '2026-10-26', 'GeoPagos', 1000, auth()->id(), $id);
        DB::table('ejecuciones_cobros')->where('id', $id)->update(['vence_en' => now()->subMinute()]);
        $this->artisan('sincronizacion:recuperar')->assertSuccessful();
        $r = $servicio->obtener($id);
        $this->assertSame('ok', $r['tareas'][0]['estado']);
        $this->assertSame('error', $r['tareas'][1]['estado']);
        $this->artisan('sincronizacion:recuperar')->assertSuccessful();
        $this->assertSame($r, $servicio->obtener($id));
        $this->ejecutar($id, 1);
        Http::assertSentCount(1);
        $nuevo = $this->postJson('/api/sincronizacion/cobros', ['modo' => 'reintentar', 'ejecucion_id' => $id])->assertStatus(202);
        $nuevo->assertJsonCount(1, 'ejecucion.tareas')->assertJsonPath('ejecucion.tareas.0.origen', 'SUCIVE');
    }

    public function test_cobertura_no_salta_huecos_y_actualizar_reconsulta_margen(): void
    {
        Queue::fake();
        $fuente = Fuente::factory()->create(['nombre' => 'GeoPagos']);
        foreach (['2026-10-23' => 0, '2026-10-24' => 1, '2026-10-25' => 0, '2026-10-26' => 0] as $fecha => $rechazadas) {
            DB::table('importaciones_cobros')->insert([
                'fuente_id' => $fuente->id, 'endpoint' => 'facturas/canceladas', 'fecha_desde' => $fecha,
                'fecha_hasta' => Carbon::parse($fecha)->addDay()->toDateString(), 'estado' => 'con_incidencias',
                'parametros' => '{}', 'resumen' => json_encode(['rechazadas' => $rechazadas]), 'fecha_inicio' => now(),
            ]);
        }
        $c = app(EjecucionesCobros::class)->cobertura()[0];
        $this->assertSame('2026-10-24', $c['hasta_exclusivo']);
        $this->assertSame(1, $c['dias_pendientes']);
        $id = $this->iniciar(['modo' => 'actualizar', 'origen' => 'GeoPagos', 'dias_reconsulta' => 1]);
        $tareas = app(EjecucionesCobros::class)->obtener($id)['tareas'];
        $this->assertSame(['2026-10-24', '2026-10-26', '2026-10-27'], array_column($tareas, 'desde'));
    }

    public function test_fallos_por_origen_incidencias_y_periodo_provisional(): void
    {
        Queue::fake();
        $id = $this->iniciar(['desde' => '2026-10-27', 'hasta' => '2026-10-28']);
        Http::fakeSequence()->push('datos secretos', 500)->push($this->pagina([
            ['CM' => '123', 'NUMERO_COBRO' => '55', 'FECHA_COBRO' => '2026-10-27', 'IMPORTE_TOTAL' => '10.00'],
        ]));
        $this->ejecutar($id, 0);
        $this->ejecutar($id, 1);
        $r = app(EjecucionesCobros::class)->obtener($id);
        $this->assertSame('error', $r['estado']);
        $this->assertSame('con_incidencias', $r['tareas'][1]['estado']);
        $this->assertTrue($r['tareas'][1]['provisional']);
        $this->assertFalse(EjecucionesCobros::completo($r['tareas'][1]));
        $this->getJson("/api/sincronizacion/cobros/{$id}/incidencias")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cm', '123')->assertJsonMissing(['PERSONA']);
        $this->assertStringNotContainsString('secretos', json_encode($r));
    }

    public function test_fragmentos_son_acotados_para_periodos_largos(): void
    {
        Queue::fake();
        $id = $this->iniciar(['desde' => '2026-09-27', 'hasta' => '2026-10-27']);
        $eventos = Event::dispatched(AvanceCobros::class)->map(fn ($args) => $args[0]);
        $this->assertCount(6, $eventos);
        foreach ($eventos as $evento) {
            $this->assertLessThan(10000, strlen(json_encode($evento->broadcastWith())));
            $this->assertSame(6, $evento->fragmentos);
        }
        $this->assertSame('en_cola', app(EjecucionesCobros::class)->obtener($id)['estado']);
    }

    public function test_broadcast_caido_conserva_resultado_y_se_recupera_por_http(): void
    {
        Queue::fake();
        $id = $this->iniciar(['origen' => 'GeoPagos']);
        Http::fake(['*' => Http::response($this->pagina())]);
        Event::partialMock()->shouldReceive('dispatch')->with(\Mockery::type(AvanceCobros::class))->andThrow(new \RuntimeException('Reverb no disponible'));
        $this->ejecutar($id, 0);
        $this->getJson('/api/sincronizacion/cobros')->assertOk()->assertJsonPath('historial.0.estado', 'ok');
    }

    public function test_recuperacion_durante_http_impide_proyectar_resultados_tardios(): void
    {
        Queue::fake();
        $id = $this->iniciar(['origen' => 'GeoPagos']);
        Http::fake(function () use ($id) {
            DB::table('ejecuciones_cobros')->where('id', $id)->update(['vence_en' => now()->subMinute()]);
            app(EjecucionesCobros::class)->recuperarInterrumpidas();

            return Http::response($this->pagina([['CM' => '123', 'NUMERO_COBRO' => '55', 'FECHA_COBRO' => '2026-10-25', 'IMPORTE_TOTAL' => '10.00']]));
        });
        $this->ejecutar($id, 0);
        $this->assertDatabaseCount('cobros_informados', 0);
        $this->assertDatabaseHas('ejecuciones_cobros', ['id' => $id, 'estado' => 'error']);
        $this->assertDatabaseHas('importaciones_cobros', ['ejecucion_id' => $id, 'estado' => 'error']);
    }
}
