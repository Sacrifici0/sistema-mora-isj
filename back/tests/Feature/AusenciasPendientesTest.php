<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ImportacionCancelada;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Models\Deuda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AusenciasPendientesTest extends TestCase
{
    use RefreshDatabase;

    private ResponseSequence $respuestas;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
        $this->respuestas = Http::fakeSequence();
        $this->travelTo(now()->startOfSecond());
    }

    private function fila(int $cm = 123, array $cambios = []): array
    {
        return array_replace(['CM' => $cm, 'NUMERO_PADRON' => '00123', 'PERSONA' => 'Persona ficticia',
            'DOCUMENTO' => '12345672', 'IMPORTE_DEUDA' => '12.34', 'DEUDA_DESDE' => '2025-01-01',
            'ULTIMO_VENCIMIENTO' => '2026-01-01', 'CONVENIO' => 'NO'], $cambios);
    }

    private function importar(array $filas, string $origen = 'Geo Tributo', ?int $limite = null, ?\Closure $progreso = null): array
    {
        $this->respuestas->push(['data' => $filas, 'meta' => ['total' => count($filas),
            'current_page' => 1, 'per_page' => $limite ?? 1000, 'last_page' => 1, 'has_more' => false]]);

        return app(ImportadorPendientes::class)->importarOrigen($origen, $progreso, limite: $limite);
    }

    public function test_ausencia_persistente_reaparicion_y_nueva_ausencia_conservan_saldo_e_historial(): void
    {
        $primera = $this->importar([$this->fila()]);
        $deuda = Deuda::first();
        $presencia = $deuda->ultima_presencia_en;
        $this->travel(1)->day();
        $ausencia = $this->importar([]);
        $this->assertSame('ok', $ausencia['estado']);
        $this->assertSame('12.34', $deuda->fresh()->importe_vencido);
        $this->assertSame('pendiente', $deuda->fresh()->estado);
        $this->assertTrue($deuda->fresh()->ausencia_detectada_en->equalTo(now()));
        $this->assertTrue($deuda->fresh()->ultima_presencia_en->equalTo($presencia));
        $this->assertSame($primera['id'], $deuda->fresh()->ultima_presencia_importacion_id);
        $this->importar([]);
        $this->assertDatabaseCount('revisiones_pendientes', 1);
        $this->travel(1)->day();
        // CM válido cuenta como presente aunque el importe se rechace.
        $reaparicion = $this->importar([$this->fila(cambios: ['IMPORTE_DEUDA' => 'inválido'])]);
        $this->assertDatabaseHas('revisiones_pendientes', ['estado' => 'finalizada_reaparicion', 'importacion_reaparicion_id' => $reaparicion['id']]);
        $this->assertNull($deuda->fresh()->ausencia_detectada_en);
        $this->assertSame('12.34', $deuda->fresh()->importe_vencido);
        $this->importar([]);
        $casos = DB::table('revisiones_pendientes')->orderBy('id')->get();
        $this->assertCount(2, $casos);
        $this->assertSame($casos[0]->id, $casos[1]->anterior_id);
        $this->assertSame('abierta', $casos[1]->estado);
    }

    public function test_identidad_invalida_bloquea_solo_su_origen_y_no_impide_presencias_validas(): void
    {
        $this->importar([$this->fila(), $this->fila(456)]);
        $this->importar([$this->fila()], 'SUCIVE');
        $resultado = $this->importar([$this->fila(cambios: ['IMPORTE_DEUDA' => 'inválido']), ['CM' => null]]);
        $this->assertDatabaseHas('importaciones_institucionales', ['id' => $resultado['id'], 'evaluacion_ausencias' => 'bloqueada_identidad']);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
        $this->importar([], 'SUCIVE');
        $this->assertDatabaseCount('revisiones_pendientes', 1);
        $this->assertSame('SUCIVE', Deuda::find(DB::table('revisiones_pendientes')->value('deuda_id'))->fuente->nombre);
    }

    public function test_cm_duplicado_no_acredita_una_descarga_integra_para_ausencias(): void
    {
        $this->importar([$this->fila(), $this->fila(456)]);
        $resultado = $this->importar([$this->fila(), $this->fila()]);
        $this->assertDatabaseHas('importaciones_institucionales', ['id' => $resultado['id'], 'evaluacion_ausencias' => 'bloqueada_duplicados']);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
    }

    public function test_cargas_limitadas_canceladas_y_fallidas_no_generan_ausencias(): void
    {
        $this->importar([$this->fila(), $this->fila(456)]);
        $this->app->detectEnvironment(fn () => 'local');
        try {
            $limitada = $this->importar([$this->fila()], limite: 10);
            $this->assertDatabaseHas('importaciones_institucionales', ['id' => $limitada['id'], 'evaluacion_ausencias' => 'omitida_parcial']);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
        $cancelada = $this->importar([$this->fila()], progreso: function ($fase, $recibidas) {
            if ($fase === 'consultando' && $recibidas > 0) {
                throw new ImportacionCancelada;
            }
        });
        $this->assertSame('cancelada', $cancelada['estado']);
        $this->respuestas->push('error', 500);
        $this->assertSame('error', app(ImportadorPendientes::class)->importarOrigen('Geo Tributo')['estado']);
        $this->respuestas->push(['data' => [], 'meta' => ['total' => 1, 'current_page' => 1,
            'per_page' => 1000, 'last_page' => 1, 'has_more' => false]]);
        $this->assertSame('error', app(ImportadorPendientes::class)->importarOrigen('Geo Tributo')['estado']);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
    }

    public function test_una_carga_anterior_no_puede_inferir_ausencias_sobre_otra_mas_nueva(): void
    {
        $this->importar([$this->fila()]);
        $resultado = $this->importar([], progreso: function ($fase) {
            if ($fase === 'procesando') {
                DB::table('importaciones_institucionales')->insert([
                    'fuente_id' => Deuda::first()->fuente_id, 'endpoint' => 'facturas/pendientes',
                    'estado' => 'en_curso', 'parcial' => false, 'limite' => null, 'fecha_inicio' => now(),
                ]);
            }
        });
        $this->assertDatabaseHas('importaciones_institucionales', ['id' => $resultado['id'], 'evaluacion_ausencias' => 'omitida_obsoleta']);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
    }

    public function test_reaparicion_tras_resolucion_conserva_decision_y_abre_otro_caso(): void
    {
        $this->importar([$this->fila()]);
        $this->importar([]);
        $anterior = DB::table('revisiones_pendientes')->value('id');
        DB::table('revisiones_pendientes')->where('id', $anterior)->update(['estado' => 'resuelta']);
        Deuda::first()->update(['estado' => 'pagada']);
        $this->importar([$this->fila()]);
        $this->importar([$this->fila()]);
        $this->assertSame('pagada', Deuda::first()->estado);
        $this->assertDatabaseHas('revisiones_pendientes', ['id' => $anterior, 'estado' => 'resuelta']);
        $this->assertDatabaseHas('revisiones_pendientes', ['anterior_id' => $anterior, 'motivo' => 'reaparicion_tras_resolucion', 'estado' => 'abierta']);
        $this->assertDatabaseCount('revisiones_pendientes', 2);
    }

    public function test_confirmacion_externa_separa_las_secciones_y_conserva_la_evidencia_si_reaparece(): void
    {
        $this->importar([$this->fila(), $this->fila(456)]);
        $this->importar([$this->fila(456)]);
        $deuda = Deuda::orderBy('id')->first();
        $this->actingAs($this->usuarioCon());
        $this->getJson('/api/cartera')->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/cartera')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/cartera?seccion=en_revision')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonFragment(['id' => $deuda->id, 'revision_pendientes_abierta' => true]);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonCount(1, 'revisiones_pendientes');
        $this->getJson('/api/cartera/resumen?seccion=en_revision')->assertOk()->assertJsonPath('padrones', 1)->assertJsonPath('deuda_vencida', '12.34')
            ->assertJsonPath('totales_por_seccion', ['activas' => 1, 'en_revision' => 1, 'pagadas' => 0]);
        $revision = $deuda->revisionesPendientes()->firstOrFail();
        $ruta = "/api/cartera/{$deuda->id}/revisiones/{$revision->id}/confirmar-pago";
        $this->postJson($ruta)->assertForbidden();
        $usuario = $this->usuarioCon('ver_cartera', 'confirmar_pagos');
        $this->actingAs($usuario);
        $this->postJson($ruta)->assertNoContent();
        $this->postJson($ruta)->assertConflict();
        $this->assertDatabaseCount('confirmaciones_pago', 1);
        $this->assertDatabaseHas('confirmaciones_pago', ['usuario_id' => $usuario->id, 'revision_id' => $revision->id,
            'confirmada_en' => now(), 'observacion_cobro_id' => null]);
        $this->getJson('/api/cartera?seccion=pagadas')->assertOk()->assertJsonPath('data.0.id', $deuda->id);
        $this->getJson('/api/cartera/resumen?seccion=en_revision')->assertOk()
            ->assertJsonPath('totales_por_seccion', ['activas' => 1, 'en_revision' => 0, 'pagadas' => 1]);
        $this->getJson('/api/cartera/resumen?q=inexistente')->assertOk()
            ->assertJsonPath('totales_por_seccion', ['activas' => 0, 'en_revision' => 0, 'pagadas' => 0]);
        $this->getJson('/api/cartera?seccion=en_revision')->assertOk()->assertJsonCount(0, 'data');
        $this->importar([$this->fila(), $this->fila(456)]);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('revision_pendientes_abierta', true);
        $this->getJson('/api/cartera?seccion=pagadas')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/cartera?seccion=en_revision')->assertOk()->assertJsonPath('data.0.id', $deuda->id);
        $this->postJson($ruta)->assertConflict();
    }

    public function test_migracion_recupera_presencias_previas_sin_abrir_casos_retroactivos(): void
    {
        $carga = $this->importar([$this->fila()]);
        $migracion = require database_path('migrations/2026_11_16_130000_detectar_ausencias_de_pendientes.php');
        $pagos = require database_path('migrations/2026_11_16_140000_resolver_pendientes_con_cobros.php');
        $pagos->down();
        $migracion->down();
        $migracion->up();
        $pagos->up();
        $this->assertSame($carga['id'], Deuda::first()->ultima_presencia_importacion_id);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
        $this->importar([]);
        $this->assertDatabaseCount('revisiones_pendientes', 1);
    }

    public function test_fallo_en_la_evaluacion_revierte_casos_y_marcas_sin_perder_observaciones(): void
    {
        $this->importar([$this->fila(), $this->fila(456)]);
        DB::statement('ALTER TABLE revisiones_pendientes ADD CONSTRAINT impedir_casos CHECK (false)');
        try {
            $resultado = $this->importar([$this->fila(456)]);
            $this->assertSame('error', $resultado['estado']);
            $this->assertDatabaseCount('revisiones_pendientes', 0);
            $this->assertSame(0, Deuda::whereNotNull('ausencia_detectada_en')->count());
            $this->assertDatabaseCount('observaciones_institucionales', 3);
            $this->assertDatabaseHas('importaciones_institucionales', ['id' => $resultado['id'], 'evaluacion_ausencias' => 'no_evaluada']);
        } finally {
            DB::statement('ALTER TABLE revisiones_pendientes DROP CONSTRAINT impedir_casos');
        }
    }

    public function test_cancelacion_justo_antes_del_cierre_no_detecta_ausencias(): void
    {
        $this->importar([$this->fila()]);
        $resultado = $this->importar([], progreso: function ($fase) {
            if ($fase === 'procesando') {
                DB::table('importaciones_institucionales')->where('estado', 'en_curso')->update(['estado' => 'cancelada']);
            }
        });
        $this->assertSame('cancelada', $resultado['estado']);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
    }

    public function test_una_deuda_solo_vista_en_carga_de_prueba_no_se_marca_ausente(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        try {
            $this->importar([$this->fila()], limite: 10);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
        $this->importar([]);
        $this->assertNull(Deuda::first()->ultima_presencia_en);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
    }
}
