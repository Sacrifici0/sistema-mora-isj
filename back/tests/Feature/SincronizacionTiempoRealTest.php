<?php

namespace Tests\Feature;

use App\Events\AvanceSincronizacion;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Jobs\SincronizarPendientes;
use App\Models\Fuente;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class SincronizacionTiempoRealTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
        Event::fake([AvanceSincronizacion::class]);
    }

    private function operador()
    {
        $user = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $user->forceFill(['estado' => 'activo'])->save();

        return $user;
    }

    private function iniciar(): int
    {
        return $this->actingAs($this->operador())->postJson('/api/sincronizacion/importaciones')
            ->assertStatus(202)->assertJsonPath('ejecucion.estado', 'en_cola')->json('ejecucion.id');
    }

    private function pagina(): array
    {
        return ['data' => [], 'meta' => ['total' => 0, 'current_page' => 1, 'per_page' => 1000, 'last_page' => 1, 'has_more' => false]];
    }

    public function test_origen_elegido_se_persiste_y_el_worker_solo_consulta_ese_origen(): void
    {
        Queue::fake();
        $this->actingAs($this->operador());
        foreach (['SUCIVE', 'Geo Tributo'] as $origen) {
            Http::fake(['*' => Http::response($this->pagina())]);
            $id = $this->postJson('/api/sincronizacion/importaciones', ['origenes' => [$origen]])
                ->assertStatus(202)->assertJsonCount(1, 'ejecucion.origenes')
                ->assertJsonPath("ejecucion.origenes.{$origen}.estado", 'pendiente')->json('ejecucion.id');
            (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
            Http::assertSentCount(1);
            Http::assertSent(fn ($r) => str_contains($r->url(), '/sucive/') === ($origen === 'SUCIVE'));
            $this->assertSame('ok', app(EjecucionesSincronizacion::class)->obtener($id)['estado']);
            $this->assertSame(1, DB::table('importaciones_institucionales')->where('ejecucion_id', $id)->count());
        }
    }

    public function test_solo_sucive_no_marca_ausencias_en_geopagos(): void
    {
        Queue::fake();
        $pagina = $this->pagina();
        $pagina['data'] = [['CM' => 123, 'IMPORTE_DEUDA' => '10.25', 'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01']];
        $pagina['meta']['total'] = 1;
        Http::fakeSequence()->push($pagina)->push($pagina)->push($this->pagina());
        $importador = app(ImportadorPendientes::class);
        foreach (['Geo Tributo', 'SUCIVE'] as $origen) {
            $importador->importarOrigen($origen);
        }
        $id = $this->actingAs($this->operador())->postJson('/api/sincronizacion/importaciones', ['origenes' => ['SUCIVE']])
            ->assertStatus(202)->json('ejecucion.id');
        (new SincronizarPendientes($id))->handle($importador, app(EjecucionesSincronizacion::class));
        $geo = Fuente::where('nombre', 'Geo Tributo')->value('id');
        $sucive = Fuente::where('nombre', 'SUCIVE')->value('id');
        $this->assertNull(DB::table('deudas')->where('fuente_id', $geo)->value('ausencia_detectada_en'));
        $this->assertNotNull(DB::table('deudas')->where('fuente_id', $sucive)->value('ausencia_detectada_en'));
        $this->assertDatabaseCount('revisiones_pendientes', 1);
    }

    public function test_origen_invalido_no_encola_sincronizacion(): void
    {
        Queue::fake();
        $this->actingAs($this->operador())->postJson('/api/sincronizacion/importaciones', ['origenes' => ['otro']])
            ->assertUnprocessable()->assertJsonValidationErrors('origenes.0');
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 0);
        Queue::assertNothingPushed();
    }

    public function test_carga_local_consulta_solo_primera_pagina_de_cada_origen_y_persiste_limite(): void
    {
        $this->app->instance('env', 'local');
        Queue::fake();
        $id = $this->actingAs($this->operador())->postJson('/api/sincronizacion/importaciones', ['limite_por_origen' => 10])
            ->assertStatus(202)->assertJsonPath('ejecucion.limite_por_origen', 10)
            ->assertJsonPath('ejecucion.parcial', true)->json('ejecucion.id');
        Http::fake(function ($solicitud) {
            $this->assertEquals(1, $solicitud['page']);
            $this->assertEquals(10, $solicitud['per_page']);

            return Http::response(['data' => array_map(fn ($cm) => [
                'CM' => $cm, 'DOCUMENTO' => '12345672', 'IMPORTE_DEUDA' => '10.25',
                'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01',
            ], range(1, 10)), 'meta' => [
                'total' => 1001, 'current_page' => 1, 'per_page' => 10, 'last_page' => 101, 'has_more' => true,
            ]]);
        });
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertSentCount(2);
        $this->assertDatabaseCount('deudas', 20);
        $respuesta = $this->getJson('/api/sincronizacion/importaciones')->assertOk()
            ->assertJsonPath('limite_maximo', ImportadorPendientes::LIMITE_MAXIMO)
            ->assertJsonPath('historial.0.estado', 'ok')->assertJsonPath('historial.0.parcial', true)
            ->assertJsonPath('historial.0.limite_por_origen', 10);
        foreach (['Geo Tributo', 'SUCIVE'] as $origen) {
            $respuesta->assertJsonPath("historial.0.origenes.{$origen}.resumen.creadas", 10)
                ->assertJsonPath("historial.0.origenes.{$origen}.total", 10);
        }
        $this->assertSame(2, DB::table('importaciones_institucionales')->where('ejecucion_id', $id)
            ->where('parcial', true)->where('limite', 10)->count());
        Event::assertDispatched(AvanceSincronizacion::class, fn ($e) => $e->ejecucion['limite_por_origen'] === 10);
    }

    public function test_carga_limitada_admite_origenes_sin_pendientes(): void
    {
        $this->app->instance('env', 'local');
        Queue::fake();
        $id = $this->actingAs($this->operador())->postJson('/api/sincronizacion/importaciones', ['limite_por_origen' => 10])
            ->assertStatus(202)->json('ejecucion.id');
        $pagina = $this->pagina();
        $pagina['meta']['per_page'] = 10;
        Http::fake(['*' => Http::response($pagina)]);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertSentCount(2);
        $this->getJson('/api/sincronizacion/importaciones')->assertOk()->assertJsonPath('historial.0.estado', 'ok')
            ->assertJsonPath('historial.0.origenes.Geo Tributo.total', 0)->assertJsonPath('historial.0.origenes.SUCIVE.total', 0);
    }

    public function test_parametros_de_carga_se_validan_y_valen_en_produccion(): void
    {
        Queue::fake();
        $this->app->instance('env', 'production');
        $this->actingAs($this->operador());
        foreach ([['limite_por_origen' => 0], ['limite_por_origen' => ImportadorPendientes::LIMITE_MAXIMO + 1],
            ['limite_por_origen' => 'diez'], ['fecha_desde' => now()->addDay()->toDateString()], ['fecha_desde' => '01/02/2026'],
            ['origenes' => []], ['origenes' => ['GeoPagos']], ['origenes' => ['SUCIVE', 'SUCIVE']]] as $datos) {
            $this->postJson('/api/sincronizacion/importaciones', $datos)->assertUnprocessable();
        }
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 0);
        Queue::assertNothingPushed();
        $this->postJson('/api/sincronizacion/importaciones', ['limite_por_origen' => 50, 'fecha_desde' => '2025-01-01', 'origenes' => ['SUCIVE']])
            ->assertStatus(202)->assertJsonPath('ejecucion.parcial', true)->assertJsonPath('ejecucion.limite_por_origen', 50)
            ->assertJsonPath('ejecucion.fecha_desde', '2025-01-01')->assertJsonPath('ejecucion.origenes', ['SUCIVE' => ['estado' => 'pendiente']]);
    }

    public function test_trabajo_importa_solo_los_origenes_elegidos_con_su_fecha(): void
    {
        Queue::fake();
        $id = $this->actingAs($this->operador())->postJson('/api/sincronizacion/importaciones', ['origenes' => ['SUCIVE'], 'fecha_desde' => '2026-01-01'])
            ->assertStatus(202)->json('ejecucion.id');
        $pagina = $this->pagina();
        $pagina['data'] = [['CM' => 7, 'DOCUMENTO' => '12345672', 'IMPORTE_DEUDA' => '1.00', 'DEUDA_DESDE' => '2025-12-31', 'ULTIMO_VENCIMIENTO' => '2026-01-01']];
        $pagina['meta']['total'] = 1;
        Http::fake(['*' => Http::response($pagina)]);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertSentCount(1);
        Http::assertSent(fn ($solicitud) => str_contains($solicitud->url(), 'sucive/facturas/pendientes') && ! isset($solicitud['fecha_desde']));
        $this->assertDatabaseCount('deudas', 0);
        $this->getJson('/api/sincronizacion/importaciones')->assertJsonPath('historial.0.estado', 'ok')
            ->assertJsonPath('historial.0.origenes.SUCIVE.resumen.revisadas', 1)->assertJsonMissingPath('historial.0.origenes.Geo Tributo');
    }

    public function test_cancelar_en_cola_impide_consultas_y_permite_otra_ejecucion(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        $respuesta = $this->postJson("/api/sincronizacion/importaciones/{$id}/detener")->assertOk()
            ->assertJsonPath('ejecucion.estado', 'cancelada')->json('ejecucion');
        $this->postJson("/api/sincronizacion/importaciones/{$id}/detener")->assertOk()
            ->assertJsonPath('ejecucion.version', $respuesta['version']);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertNothingSent();
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202);
        Event::assertDispatched(AvanceSincronizacion::class, fn ($e) => $e->ejecucion['estado'] === 'cancelada');
    }

    public function test_detener_durante_consulta_conserva_lote_previo_y_no_importa_respuesta_tardia(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        $consultas = 0;
        Http::fake(function () use ($id, &$consultas) {
            $consultas++;
            $pagina = $this->pagina();
            $pagina['data'] = [['CM' => 123 + $consultas, 'DOCUMENTO' => '12345672', 'IMPORTE_DEUDA' => '10.25',
                'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01']];
            if ($consultas === 1) {
                $pagina['data'] = [...$pagina['data'], ...array_fill(0, 999, [])];
            }
            $pagina['meta'] = ['total' => 1001, 'current_page' => $consultas, 'per_page' => 1000, 'last_page' => 2, 'has_more' => $consultas === 1];
            if ($consultas === 2) {
                $this->assertDatabaseCount('deudas', 1);
                $this->postJson("/api/sincronizacion/importaciones/{$id}/detener")->assertOk()->assertJsonPath('ejecucion.estado', 'deteniendo');
                $this->postJson('/api/sincronizacion/importaciones')->assertStatus(409);
            }

            return Http::response($pagina);
        });
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertSentCount(2);
        $this->assertDatabaseCount('deudas', 1);
        $this->assertDatabaseCount('importaciones_institucionales', 1);
        $this->getJson('/api/sincronizacion/importaciones')->assertOk()
            ->assertJsonPath('historial.0.estado', 'cancelada')->assertJsonPath('historial.0.parcial', true)
            ->assertJsonPath('historial.0.limite_por_origen', null)
            ->assertJsonPath('historial.0.origenes.Geo Tributo.resumen.procesadas', 1)
            ->assertJsonPath('historial.0.origenes.Geo Tributo.resumen.revisadas', 1000)
            ->assertJsonPath('historial.0.origenes.Geo Tributo.total', 1001)
            ->assertJsonPath('historial.0.origenes.SUCIVE.estado', 'cancelada');
        $primera = $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias")->assertOk()
            ->assertJsonCount(50, 'data')->assertJsonPath('meta.total', 999)->assertJsonPath('meta.last_page', 20)
            ->assertJsonMissingPath('data.0.datos')->json('data');
        $ultima = $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias?page=20")->assertOk()
            ->assertJsonCount(49, 'data')->assertJsonPath('meta.from', 951)->json('data');
        $this->assertEmpty(array_intersect(array_column($primera, 'id'), array_column($ultima, 'id')));
        Event::assertDispatched(AvanceSincronizacion::class, fn ($e) => ($e->ejecucion['origenes']['Geo Tributo']['total'] ?? null) === 1001
            && ($e->ejecucion['origenes']['Geo Tributo']['resumen']['revisadas'] ?? null) === 1000);
        (new SincronizarPendientes($id))->failed(new \RuntimeException('Fallo tardío'));
        $this->assertSame('cancelada', app(EjecucionesSincronizacion::class)->obtener($id)['estado']);
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202);
    }

    public function test_detener_exige_permisos_y_no_altera_ejecuciones_finalizadas(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        $operador = auth()->user();
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))->postJson("/api/sincronizacion/importaciones/{$id}/detener")->assertForbidden();
        $this->actingAs($operador)->postJson('/api/sincronizacion/importaciones/999999/detener')->assertNotFound();
        Http::fake(['*' => Http::response($this->pagina())]);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        $antes = app(EjecucionesSincronizacion::class)->obtener($id);
        $this->postJson("/api/sincronizacion/importaciones/{$id}/detener")->assertOk()->assertJsonPath('ejecucion.estado', 'ok');
        $this->assertSame($antes, app(EjecucionesSincronizacion::class)->obtener($id));
    }

    #[Group('SIN-02')]
    public function test_inicio_encola_atomicamente_sin_consultar_api_y_rechaza_duplicados(): void
    {
        $id = $this->iniciar();
        $this->assertDatabaseHas('jobs', ['queue' => 'institucional']);
        $this->assertDatabaseCount('jobs', 1);
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(409)->assertJsonPath('ejecucion.id', $id);
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
        Event::assertDispatched(AvanceSincronizacion::class, fn ($e) => $e->ejecucion['estado'] === 'en_cola');
    }

    public function test_trabajo_publica_fases_y_estado_recuperable_sin_reimportar_al_repetirse(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        Http::fake(['*' => Http::response($this->pagina())]);
        $job = new SincronizarPendientes($id);
        $job->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        $job->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertSentCount(2);
        $this->getJson('/api/sincronizacion/importaciones')->assertOk()
            ->assertJsonPath('historial.0.estado', 'ok')
            ->assertJsonPath('historial.0.origenes.Geo Tributo.resumen.recibidas', 0)
            ->assertJsonPath('historial.0.origenes.SUCIVE.estado', 'ok');
        $this->assertDatabaseCount('importaciones_institucionales', 2);
        $this->assertDatabaseCount('sincronizaciones', 0);
        $this->assertSame(0, app(EjecucionesSincronizacion::class)->obtener($id)['origenes']['Geo Tributo']['total']);
        foreach (['consultando', 'procesando', 'ok'] as $fase) {
            Event::assertDispatched(AvanceSincronizacion::class, fn ($e) => $e->ejecucion['origenes']['Geo Tributo']['estado'] === $fase);
        }
        Event::assertDispatched(AvanceSincronizacion::class, function ($evento) {
            $this->assertSame('private-sincronizacion', $evento->broadcastOn()[0]->name);
            $this->assertArrayNotHasKey('user_id', $evento->ejecucion);
            $this->assertStringNotContainsString('secreto', json_encode($evento->broadcastWith()));

            return $evento->ejecucion['estado'] === 'ok' && $evento->ejecucion['version'] > 1;
        });
    }

    public function test_permiso_activo_exigido_en_inicio_lectura_y_canal_privado(): void
    {
        $this->getJson('/api/sincronizacion/importaciones')->assertUnauthorized();
        $this->postJson('/api/sincronizacion/importaciones')->assertUnauthorized();
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sincronizacion'])->assertUnauthorized();
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'clave-publica',
            'broadcasting.connections.reverb.secret' => 'secreto', 'broadcasting.connections.reverb.app_id' => 'app']);
        // El entorno de pruebas arrancó con broadcaster null; registrar el canal en Reverb.
        require base_path('routes/channels.php');
        $lector = $this->usuarioCon('ver_sincronizacion');
        $lector->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($lector)->getJson('/api/sincronizacion/importaciones')->assertOk();
        $this->postJson('/api/sincronizacion/importaciones')->assertForbidden();
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sincronizacion'])->assertOk()->assertJsonStructure(['auth']);
        $lector->update(['estado' => 'inactivo']);
        $this->getJson('/api/sincronizacion/importaciones')->assertForbidden();
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sincronizacion'])->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera'))->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sincronizacion'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_fallo_de_un_origen_se_informa_sin_ocultar_el_otro(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        Http::fakeSequence()->push('datos-privados', 500)->push($this->pagina());
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        $respuesta = $this->getJson('/api/sincronizacion/importaciones')->assertOk()
            ->assertJsonPath('historial.0.estado', 'error')->assertJsonPath('historial.0.origenes.SUCIVE.estado', 'ok');
        $this->assertStringNotContainsString('datos-privados', $respuesta->getContent());
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202);
    }

    public function test_recuperacion_cierra_vencidas_y_trabajo_tardio_no_importa(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        DB::table('ejecuciones_sincronizacion')->where('id', $id)->update(['vence_en' => now()->subMinute()]);
        $this->artisan('sincronizacion:recuperar')->assertSuccessful();
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        Http::assertNothingSent();
        $this->getJson('/api/sincronizacion/importaciones')->assertJsonPath('historial.0.estado', 'error');
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202);
    }

    public function test_failed_del_worker_libera_ejecucion_y_no_publica_excepcion(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        (new SincronizarPendientes($id))->failed(new \RuntimeException('documento-privado'));
        $respuesta = $this->getJson('/api/sincronizacion/importaciones')->assertJsonPath('historial.0.estado', 'error');
        $this->assertStringNotContainsString('documento-privado', $respuesta->getContent());
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202);
    }

    public function test_cuenta_revocada_antes_de_trabajar_no_importa(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        auth()->user()->update(['estado' => 'inactivo']);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        $this->assertSame('error', app(EjecucionesSincronizacion::class)->obtener($id)['estado']);
        Http::assertNothingSent();
    }

    public function test_worker_consume_la_cola_de_base_de_datos_y_finaliza(): void
    {
        $id = $this->iniciar();
        Http::fake(['*' => Http::response($this->pagina())]);
        $this->artisan('queue:work', ['connection' => 'institucional', '--queue' => 'institucional', '--once' => true, '--tries' => 1])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame('ok', app(EjecucionesSincronizacion::class)->obtener($id)['estado']);
        Http::assertSentCount(2);
    }

    public function test_reverb_caido_no_revierte_estado_persistido(): void
    {
        Queue::fake();
        $user = $this->operador();
        Event::partialMock()->shouldReceive('dispatch')->with(\Mockery::type(AvanceSincronizacion::class))->andThrow(new \RuntimeException('Reverb no disponible'));
        $resultado = app(EjecucionesSincronizacion::class)->iniciar($user);
        $this->assertTrue($resultado['nueva']);
        $this->assertSame('en_cola', app(EjecucionesSincronizacion::class)->obtener($resultado['ejecucion']['id'])['estado']);
    }

    public function test_incidencias_son_consultables_solo_con_permiso_y_por_ejecucion(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        $pagina = $this->pagina();
        $pagina['data'] = [['CM' => 123, 'DOCUMENTO' => null, 'IMPORTE_DEUDA' => null,
            'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01']];
        $pagina['meta']['total'] = 1;
        Http::fake(['*' => Http::response($pagina)]);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.incidencias.0', 'Documento ausente; padrón pendiente de vinculación.')
            ->assertJsonMissingPath('data.0.datos');
        $this->getJson('/api/sincronizacion/importaciones/999999/incidencias')->assertNotFound();
        $primera = $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias?per_page=1&page=1")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2)->json('data.0.id');
        $segunda = $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias?per_page=1&page=2")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.current_page', 2)->json('data.0.id');
        $this->assertNotSame($primera, $segunda);
        $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias?per_page=101")->assertUnprocessable();
        $this->getJson("/api/sincronizacion/importaciones/{$id}/incidencias?page=0")->assertUnprocessable();
        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson("/api/sincronizacion/importaciones/{$id}/incidencias")->assertForbidden();
    }

    public function test_recuperacion_de_worker_interrumpido_conserva_origen_confirmado_y_es_idempotente(): void
    {
        Queue::fake();
        $id = $this->iniciar();
        $ejecuciones = app(EjecucionesSincronizacion::class);
        $ejecuciones->comenzar($id);
        $pagina = $this->pagina();
        $pagina['data'] = [['CM' => 123, 'DOCUMENTO' => '12345672', 'IMPORTE_DEUDA' => '10.25',
            'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01']];
        $pagina['meta']['total'] = 1;
        Http::fake(['*' => Http::response($pagina)]);
        app(ImportadorPendientes::class)->importarOrigen('Geo Tributo', null, $id);
        $abierta = DB::table('importaciones_institucionales')->insertGetId([
            'fuente_id' => Fuente::firstOrCreate(['nombre' => 'SUCIVE'])->id,
            'endpoint' => 'sucive/facturas/pendientes', 'estado' => 'en_curso', 'parcial' => true,
            'limite' => 100, 'fecha_inicio' => now(), 'ejecucion_id' => $id,
        ]);
        // Corte después del commit del origen, antes de publicar su resultado.
        DB::table('ejecuciones_sincronizacion')->where('id', $id)->update(['vence_en' => now()->subSecond()]);
        $this->artisan('sincronizacion:recuperar')->assertSuccessful();
        $resultado = $ejecuciones->obtener($id);
        $this->assertSame('error', $resultado['estado']);
        $this->assertSame('ok', $resultado['origenes']['Geo Tributo']['estado']);
        $this->assertSame('aplicada', $resultado['origenes']['Geo Tributo']['evaluacion_ausencias']);
        $this->assertSame(1, $resultado['origenes']['Geo Tributo']['resumen']['recibidas']);
        $this->assertSame('error', $resultado['origenes']['SUCIVE']['estado']);
        $this->assertDatabaseCount('deudas', 1);
        $this->assertDatabaseHas('deudas', ['importe_vencido' => '10.25', 'estado' => 'pendiente']);
        $this->assertDatabaseHas('importaciones_institucionales', ['id' => $abierta, 'estado' => 'error']);
        $this->artisan('sincronizacion:recuperar')->assertSuccessful();
        $this->assertSame($resultado, $ejecuciones->obtener($id));
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), $ejecuciones);
        Http::assertSentCount(1);
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202);
    }
}
