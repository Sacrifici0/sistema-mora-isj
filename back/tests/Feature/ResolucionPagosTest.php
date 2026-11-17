<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ImportadorCobros;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Jobs\ConsultarCobrosRevision;
use App\Models\Deuda;
use App\Models\User;
use App\Services\Sincronizacion\ConsultasRevision;
use Database\Seeders\AuthSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ResolucionPagosTest extends TestCase
{
    use RefreshDatabase;

    private ResponseSequence $respuestas;

    private mixed $colaReal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 16)->setTime(12, 0));
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
        $this->respuestas = Http::fakeSequence();
        $this->colaReal = Queue::getFacadeRoot();
        Queue::fake([ConsultarCobrosRevision::class]);
    }

    private function pagina(array $filas, int $cantidad = 100): array
    {
        return ['data' => $filas, 'meta' => ['total' => count($filas), 'current_page' => 1,
            'per_page' => $cantidad, 'last_page' => 1, 'has_more' => false]];
    }

    private function pendientes(bool $presente, string $origen = 'Geo Tributo'): void
    {
        $this->respuestas->push($this->pagina($presente ? [[
            'CM' => 123, 'NUMERO_PADRON' => '00123', 'PERSONA' => 'Persona ficticia', 'DOCUMENTO' => '12345672',
            'IMPORTE_DEUDA' => '100.00', 'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01',
        ]] : [], 1000));
        $this->assertSame('ok', app(ImportadorPendientes::class)->importarOrigen($origen)['estado']);
    }

    private function caso(string $origen = 'Geo Tributo'): int
    {
        $this->pendientes(true, $origen);
        $this->pendientes(false, $origen);

        return DB::table('revisiones_pendientes')->orderByDesc('id')->value('id');
    }

    private function cobro(array $cambios = []): array
    {
        return array_replace(['CM' => 123, 'NUMERO_PADRON' => '123', 'NUMERO_COBRO' => 99,
            'FECHA_COBRO' => '2026-11-16', 'IMPORTE_TOTAL' => '100.00', 'MOTIVO_ANULACION' => 'PAGO'], $cambios);
    }

    private function procesar(int $consulta): void
    {
        (new ConsultarCobrosRevision($consulta))->handle(app(ConsultasRevision::class), app(ImportadorCobros::class));
    }

    private function consultar(int $caso, array $filas): int
    {
        $consulta = app(ConsultasRevision::class)->solicitar($caso);
        $this->respuestas->push($this->pagina($filas));
        $this->procesar($consulta);

        return $consulta;
    }

    private function confirmar(int $caso, ?int $evidencia = null)
    {
        return $this->postJson("/api/revisiones-pendientes/{$caso}/confirmar-pago", [
            'observacion_cobro_id' => $evidencia ?? DB::table('observaciones_cobros')->orderByDesc('id')->value('id'),
            'verificado_en_origen' => true, 'observaciones' => 'Revisé la ausencia y los cobros asociados.',
        ]);
    }

    public function test_ausencia_encola_una_consulta_filtrada_y_confirmacion_mueve_a_pagadas(): void
    {
        $caso = $this->caso('SUCIVE');
        Queue::assertPushed(ConsultarCobrosRevision::class, 1);
        $consulta = $this->consultar($caso, [$this->cobro()]);
        Queue::assertPushed(ConsultarCobrosRevision::class, 1);
        $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'estado' => 'pago_informado', 'intentos' => 1]);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/sucive/facturas/canceladas?') && $r['cm'] === '123'
            && $r['numero_padron'] === '00123' && $r['fecha_desde'] === '2025-01-01' && $r['fecha_hasta'] === '2026-11-17');
        $this->assertSame('pendiente', Deuda::first()->estado);
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $confirmacion = $this->confirmar($caso)->assertOk()->json('confirmacion_id');
        $this->assertSame('100.00', Deuda::first()->importe_vencido);
        $this->assertSame('pagada', Deuda::first()->estado);
        $this->getJson('/api/cartera')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('padrones', 0);
        $this->getJson('/api/cartera?seccion=pagadas')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.confirmacion_pago_id', $confirmacion);
        $this->getJson('/api/cartera/resumen?seccion=pagadas')->assertOk()->assertJsonPath('deuda_vencida', '100.00');
        $this->getJson('/api/cartera/'.Deuda::first()->id)->assertOk()
            ->assertJsonPath('confirmaciones_pago.0.id', $confirmacion)
            ->assertJsonPath('revisiones_pendientes.0.consultas_cobros.0.estado', 'pago_informado');
        $this->assertDatabaseHas('auditorias', ['entidad' => 'deuda', 'accion' => 'confirmar_pago']);
        $this->confirmar($caso)->assertUnprocessable();
        $this->assertDatabaseCount('confirmaciones_pago', 1);
    }

    public function test_vacio_motivo_desconocido_y_coincidencias_incorrectas_no_habilitan_pago(): void
    {
        $caso = $this->caso();
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $consulta = $this->consultar($caso, []);
        $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'estado' => 'sin_coincidencias']);
        $this->confirmar($caso, 999)->assertUnprocessable();
        foreach ([['MOTIVO_ANULACION' => 'OTRO'], ['MOTIVO_ANULACION' => null], ['CM' => 999], ['NUMERO_PADRON' => '999']] as $cambios) {
            $consulta = $this->consultar($caso, [$this->cobro($cambios)]);
            $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'estado' => 'requiere_interpretacion']);
            $this->confirmar($caso)->assertUnprocessable();
        }
        $this->assertDatabaseCount('confirmaciones_pago', 0);
        $this->assertDatabaseHas('cobros_informados', ['motivo_anulacion' => null]);
    }

    public function test_cobro_historico_se_muestra_sin_descontar_el_saldo_ni_confirmar_una_deuda_presente(): void
    {
        $this->respuestas->push($this->pagina([[
            'CM' => 1001, 'NUMERO_PADRON' => 100001, 'IMPORTE_DEUDA' => '14018.52',
            'DEUDA_DESDE' => '2025-09-05', 'ULTIMO_VENCIMIENTO' => '2026-10-08',
        ]], 1000));
        app(ImportadorPendientes::class)->importarOrigen('Geo Tributo');
        $this->respuestas->push($this->pagina([$this->cobro([
            'CM' => 1001, 'NUMERO_PADRON' => 100001, 'NUMERO_COBRO' => 728024,
            'FECHA_COBRO' => '2026-04-30', 'IMPORTE_TOTAL' => '1961.00',
        ])]));
        app(ImportadorCobros::class)->importar('2025-05-09', '2026-11-17', 'Geo Tributo', filtros: ['cm' => 1001, 'numero_padron' => 100001]);

        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $this->getJson('/api/cartera')->assertOk()->assertJsonPath('data.0.importe_vencido', '14018.52')
            ->assertJsonPath('data.0.tiene_pagos_informados', true)->assertJsonPath('data.0.estado', 'pendiente');
        $this->assertDatabaseCount('revisiones_pendientes', 0);
        $this->assertDatabaseCount('confirmaciones_pago', 0);
        $this->assertSame('14018.52', Deuda::first()->importe_vencido);
    }

    public function test_reintentos_transitorios_son_tres_y_conservan_todos_los_intentos(): void
    {
        $caso = $this->caso();
        $consulta = DB::table('consultas_revision')->value('id');
        for ($i = 1; $i <= 3; $i++) {
            $this->respuestas->push('error privado', 503);
            $this->procesar($consulta);
            $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'intentos' => $i, 'estado' => $i < 3 ? 'en_cola' : 'fallida']);
        }
        $this->procesar($consulta);
        Http::assertSentCount(5); // Dos cargas de pendientes y tres intentos de cobros.
        $this->assertDatabaseCount('intentos_consulta_revision', 3);
        Queue::assertPushed(ConsultarCobrosRevision::class, 3);
        $nueva = $this->consultar($caso, [$this->cobro()]);
        $this->assertNotSame($consulta, $nueva);
        $this->assertDatabaseCount('intentos_consulta_revision', 4);
    }

    public function test_error_permanente_no_se_reintenta_y_consulta_incompleta_no_confirma(): void
    {
        $caso = $this->caso();
        $consulta = DB::table('consultas_revision')->value('id');
        $this->respuestas->push('sin autorización', 401);
        $this->procesar($consulta);
        $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'estado' => 'fallida', 'intentos' => 1]);
        $nueva = app(ConsultasRevision::class)->solicitar($caso);
        $pagina = $this->pagina([$this->cobro()]);
        $pagina['meta']['total'] = 2;
        $this->respuestas->push($pagina);
        $this->procesar($nueva);
        $this->assertDatabaseHas('consultas_revision', ['id' => $nueva, 'estado' => 'fallida']);
        $this->assertDatabaseCount('cobros_informados', 0);
    }

    public function test_cobro_en_paginacion_inestable_se_conserva_pero_no_habilita_confirmacion(): void
    {
        $caso = $this->caso();
        $consulta = DB::table('consultas_revision')->value('id');
        $filas = [$this->cobro(), ...array_map(fn ($cm) => $this->cobro(['CM' => $cm]), range(1000, 1098))];
        $this->respuestas->push(['data' => $filas, 'meta' => ['total' => 101, 'current_page' => 1,
            'per_page' => 100, 'last_page' => 2, 'has_more' => true]])
            ->push(['data' => [$this->cobro(['CM' => 1099]), $this->cobro(['CM' => 1100])],
                'meta' => ['total' => 102, 'current_page' => 2, 'per_page' => 100, 'last_page' => 2, 'has_more' => false]]);
        $this->procesar($consulta);
        $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'estado' => 'requiere_interpretacion']);
        $evidencia = DB::table('observaciones_cobros')->where('resultado', 'creadas')->value('id');
        $this->assertNotNull($evidencia);
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $this->confirmar($caso, $evidencia)->assertUnprocessable();
        $this->assertDatabaseCount('confirmaciones_pago', 0);
        $this->assertSame('100.00', Deuda::first()->importe_vencido);
    }

    public function test_reversion_exige_motivo_conserva_historial_y_permite_reconfirmar(): void
    {
        $caso = $this->caso();
        $this->consultar($caso, [$this->cobro()]);
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $id = $this->confirmar($caso)->assertOk()->json('confirmacion_id');
        $this->postJson("/api/confirmaciones-pago/{$id}/revertir", [])->assertUnprocessable();
        $this->postJson("/api/confirmaciones-pago/{$id}/revertir", ['motivo' => 'Confirmación equivocada.'])->assertOk();
        $this->assertSame('pendiente', Deuda::first()->estado);
        $this->assertDatabaseHas('confirmaciones_pago', ['id' => $id, 'motivo_reversion' => 'Confirmación equivocada.']);
        $this->assertDatabaseHas('revisiones_pendientes', ['id' => $caso, 'estado' => 'abierta']);
        $this->postJson("/api/confirmaciones-pago/{$id}/revertir", ['motivo' => 'Otra vez'])->assertUnprocessable();
        $this->confirmar($caso)->assertOk();
        $this->assertDatabaseCount('confirmaciones_pago', 2);
        $this->assertDatabaseHas('auditorias', ['accion' => 'revertir_pago']);
    }

    public function test_reaparicion_de_pagada_vuelve_a_activas_sin_borrar_confirmacion(): void
    {
        $caso = $this->caso();
        $this->consultar($caso, [$this->cobro()]);
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $id = $this->confirmar($caso)->assertOk()->json('confirmacion_id');
        $this->pendientes(true);
        $this->assertSame('en_revision', Deuda::first()->estado);
        $this->assertNull(Deuda::first()->confirmacion_pago_id);
        $this->assertNotNull(DB::table('confirmaciones_pago')->where('id', $id)->value('reaparecida_en'));
        $this->getJson('/api/cartera')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.revision_pendientes_abierta', true);
        $this->getJson('/api/cartera?seccion=pagadas')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('revisiones_pendientes', ['anterior_id' => $caso, 'motivo' => 'reaparicion_tras_resolucion']);
        $this->assertDatabaseHas('auditorias', ['accion' => 'reaparicion_tras_pago']);
        $this->postJson("/api/confirmaciones-pago/{$id}/revertir", ['motivo' => 'Pedido desactualizado'])->assertUnprocessable();
    }

    public function test_permisos_verificacion_explicita_y_evidencia_de_otro_origen(): void
    {
        $caso = $this->caso();
        $this->consultar($caso, [$this->cobro()]);
        $otra = $this->caso('SUCIVE');
        $this->consultar($otra, [$this->cobro()]);
        $evidenciaAjena = DB::table('observaciones_cobros')->orderByDesc('id')->value('id');
        $this->confirmar($caso)->assertUnauthorized();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->confirmar($caso)->assertForbidden();
        $this->postJson("/api/revisiones-pendientes/{$caso}/consultar-cobros")->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $this->confirmar($caso, $evidenciaAjena)->assertUnprocessable();
        $this->postJson("/api/revisiones-pendientes/{$caso}/confirmar-pago", ['observacion_cobro_id' => 1,
            'observaciones' => 'Sin verificar', 'verificado_en_origen' => false])->assertUnprocessable();
        $this->assertDatabaseCount('confirmaciones_pago', 0);
    }

    public function test_cortes_congelan_la_confirmacion_manual_y_conservan_historial_tras_reaparicion(): void
    {
        $caso = $this->caso();
        $this->consultar($caso, [$this->cobro()]);
        $usuario = $this->usuarioCon('ver_cartera', 'confirmar_pagos', 'ver_seguimiento');
        $this->actingAs($usuario);
        $deuda = Deuda::first();
        $muestra = \App\Models\Muestra::create(['nombre' => 'Historial de pago', 'criterio' => ['tipo' => 'individual'], 'creada_por' => $usuario->id]);
        $muestra->padrones()->attach($deuda->padron_id);
        $generador = app(\App\Services\Seguimiento\GenerarCorte::class);
        $antes = $generador->generar($muestra, 'manual', $usuario->id);
        $confirmacion = $this->confirmar($caso)->assertOk()->json('confirmacion_id');
        $this->travel(1)->minute();
        $pagada = $generador->generar($muestra, 'manual', $usuario->id);
        $filaPagada = DB::table('corte_padrones')->where('corte_id', $pagada->id)->first();
        $this->assertSame('pagada', $filaPagada->estado_deuda);
        $this->assertSame($confirmacion, json_decode($filaPagada->confirmacion_pago, true)['id']);
        $this->assertNull(DB::table('corte_padrones')->where('corte_id', $antes->id)->value('confirmacion_pago'));

        $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$antes->id}&hasta={$pagada->id}")
            ->assertOk()->assertJsonPath('hasta.indicadores.pagos_confirmados', 1)
            ->assertJsonPath('detalle.data.0.confirmacion_hasta.id', $confirmacion)
            ->assertJsonPath('detalle.data.0.confirmacion_hasta.usuario_nombre', $usuario->name)
            ->assertJsonPath('detalle.data.0.revision_desde', true);

        $this->travel(1)->minute();
        $this->pendientes(true);
        $reaparecida = $generador->generar($muestra, 'manual', $usuario->id);
        $this->assertEquals($filaPagada, DB::table('corte_padrones')->where('corte_id', $pagada->id)->first());
        $this->getJson("/api/muestras/{$muestra->id}/comparacion?desde={$pagada->id}&hasta={$reaparecida->id}")
            ->assertOk()->assertJsonPath('hasta.indicadores.pagos_confirmados', 0)
            ->assertJsonPath('hasta.indicadores.en_revision', 1)
            ->assertJsonPath('detalle.data.0.estado_deuda_hasta', 'en_revision')
            ->assertJsonPath('detalle.data.0.confirmacion_desde.id', $confirmacion)
            ->assertJsonPath('detalle.data.0.confirmacion_hasta', null);
    }

    public function test_reaparicion_antes_de_procesar_cancela_consulta_sin_http(): void
    {
        $this->caso();
        $consulta = DB::table('consultas_revision')->value('id');
        $this->pendientes(true);
        $this->procesar($consulta);
        $this->assertDatabaseHas('consultas_revision', ['id' => $consulta, 'estado' => 'cancelada', 'intentos' => 0]);
        Http::assertSentCount(3);
    }

    public function test_consulta_repetida_y_trabajo_duplicado_no_duplican_cobros(): void
    {
        $caso = $this->caso();
        $id = DB::table('consultas_revision')->value('id');
        $this->assertSame($id, app(ConsultasRevision::class)->solicitar($caso));
        $this->consultar($caso, [$this->cobro()]);
        $this->procesar($id);
        $this->consultar($caso, [$this->cobro()]);
        $this->assertDatabaseCount('cobros_informados', 1);
        $this->assertDatabaseCount('consultas_revision', 2);
        $this->assertDatabaseCount('intentos_consulta_revision', 2);
    }

    public function test_comando_encola_casos_anteriores_solo_una_vez(): void
    {
        $this->caso();
        DB::table('consultas_revision')->delete();
        $this->artisan('revisiones:encolar-cobros')->assertSuccessful();
        $this->artisan('revisiones:encolar-cobros')->assertSuccessful();
        $this->assertDatabaseCount('consultas_revision', 1);
    }

    public function test_reconsulta_manual_conserva_responsable_sin_generar_auditoria_de_sincronizacion(): void
    {
        $caso = $this->caso();
        $this->consultar($caso, []);
        $usuario = $this->usuarioCon('ver_cartera', 'confirmar_pagos');
        $id = $this->actingAs($usuario)->postJson("/api/revisiones-pendientes/{$caso}/consultar-cobros")
            ->assertStatus(202)->json('consulta_id');
        $this->assertDatabaseHas('consultas_revision', ['id' => $id, 'usuario_id' => $usuario->id, 'estado' => 'en_cola']);
        $this->assertDatabaseMissing('auditorias', ['tipo_operacion' => 'SINCRONIZAR']);
    }

    public function test_worker_real_procesa_la_consulta_encolada_y_conserva_la_deuda_activa(): void
    {
        Queue::swap($this->colaReal);
        $this->caso();
        $this->assertDatabaseCount('jobs', 1);
        $this->respuestas->push($this->pagina([$this->cobro()]));
        $this->artisan('queue:work', ['connection' => 'institucional', '--queue' => 'institucional', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('consultas_revision', ['estado' => 'pago_informado', 'intentos' => 1]);
        $this->assertSame('pendiente', Deuda::first()->estado);
    }

    public function test_bloqueo_global_impide_consultas_simultaneas(): void
    {
        $this->caso();
        config(['database.connections.bloqueo_revision' => config('database.connections.pgsql')]);
        $otra = DB::connection('bloqueo_revision');
        $otra->select('SELECT pg_advisory_lock(271026, 6)');
        try {
            $this->procesar(DB::table('consultas_revision')->value('id'));
            $this->assertDatabaseHas('consultas_revision', ['estado' => 'en_cola', 'intentos' => 0]);
            Http::assertSentCount(2);
        } finally {
            $otra->select('SELECT pg_advisory_unlock(271026, 6)');
            DB::purge('bloqueo_revision');
        }
    }

    public function test_reconsulta_nueva_invalida_la_evidencia_anterior_para_confirmar(): void
    {
        $caso = $this->caso();
        $this->consultar($caso, [$this->cobro()]);
        $evidencia = DB::table('observaciones_cobros')->value('id');
        $this->consultar($caso, []);
        $this->actingAs($this->usuarioCon('ver_cartera', 'confirmar_pagos'));
        $this->confirmar($caso, $evidencia)->assertUnprocessable();
    }

    public function test_roles_iniciales_asignan_confirmacion_solo_a_administrador_y_aprobador(): void
    {
        $this->seed(AuthSeeder::class);
        foreach (['ADMINISTRADOR' => true, 'APROBADOR' => true, 'ANALISTA' => false, 'NOTIFICADOR' => false] as $rol => $permitido) {
            $usuario = User::whereHas('roles', fn ($q) => $q->where('nombre', $rol))->firstOrFail();
            $this->assertSame($permitido, $usuario->tienePermiso('confirmar_pagos'));
        }
    }

    public function test_trabajo_interrumpido_conserva_intento_y_reintenta_sin_duplicarlo(): void
    {
        $this->caso();
        $id = DB::table('consultas_revision')->value('id');
        DB::table('consultas_revision')->where('id', $id)->update(['estado' => 'en_curso', 'intentos' => 1, 'iniciada_en' => now()->subHour()]);
        DB::table('intentos_consulta_revision')->insert(['consulta_id' => $id, 'numero' => 1, 'iniciado_en' => now()->subHour()]);
        $this->procesar($id);
        $this->assertDatabaseHas('consultas_revision', ['id' => $id, 'estado' => 'en_cola']);
        $this->assertDatabaseHas('intentos_consulta_revision', ['consulta_id' => $id, 'numero' => 1, 'estado' => 'fallida']);
        $this->respuestas->push($this->pagina([$this->cobro()]));
        $this->procesar($id);
        $this->assertDatabaseHas('consultas_revision', ['id' => $id, 'estado' => 'pago_informado', 'intentos' => 2]);
    }
}
