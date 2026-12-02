<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\Canal;
use App\Models\ConfiguracionAccionMora;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class TiposAccionTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_vigente_y_edicion_preservan_referencias_anteriores(): void
    {
        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));
        $anterior = RangoMora::factory()->temprana()->create(['version' => 1]);
        $vigente = RangoMora::factory()->temprana()->create(['version' => 2]);
        RangoMora::factory()->temprana()->create(['version' => 3, 'fecha_desde' => now()->addDays(10)]);
        $tipo = TipoAccion::factory()->create();
        $config = ConfiguracionAccionMora::factory()->create(['tipo_accion_id' => $tipo->id, 'rango_mora_id' => $anterior->id]);

        $this->getJson('/api/tipos-accion/catalogos')->assertOk()
            ->assertJsonCount(1, 'segmentos')->assertJsonPath('segmentos.0.id', $vigente->id);
        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", ['configuraciones' => [
            ['rango_mora_id' => $anterior->id, 'canal_id' => null],
        ]])->assertUnprocessable();
        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", ['configuraciones' => [
            ['rango_mora_id' => $vigente->id, 'canal_id' => null],
        ]])->assertOk();
        $this->assertModelExists($config);
    }

    public function test_los_endpoints_exigen_autenticacion(): void
    {
        $this->getJson('/api/tipos-accion')->assertUnauthorized();
        $this->getJson('/api/tipos-accion/catalogos')->assertUnauthorized();
        $this->postJson('/api/tipos-accion')->assertUnauthorized();
        $this->putJson('/api/tipos-accion/1')->assertUnauthorized();
        $this->deleteJson('/api/tipos-accion/1')->assertUnauthorized();
        $this->putJson('/api/tipos-accion/1/segmentos')->assertUnauthorized();
        $this->getJson('/api/deudas/1/acciones-disponibles')->assertUnauthorized();
    }

    public function test_la_administracion_exige_el_permiso_administrar_tipos_accion(): void
    {
        $tipo = TipoAccion::factory()->create();

        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/tipos-accion')->assertForbidden();
        $this->getJson('/api/tipos-accion/catalogos')->assertForbidden();
        $this->postJson('/api/tipos-accion', ['nombre' => 'Test'])->assertForbidden();
        $this->putJson("/api/tipos-accion/{$tipo->id}", ['nombre' => 'Test'])->assertForbidden();
        $this->deleteJson("/api/tipos-accion/{$tipo->id}")->assertForbidden();
        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", ['configuraciones' => []])->assertForbidden();
    }

    public function test_las_acciones_disponibles_exigen_ver_cartera(): void
    {
        $deuda = Deuda::factory()->create();

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $this->getJson("/api/deudas/{$deuda->id}/acciones-disponibles")->assertForbidden();
    }

    public function test_alta_y_edicion_de_un_tipo(): void
    {
        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $response = $this->postJson('/api/tipos-accion', [
            'nombre' => 'Intimación formal',
            'descripcion' => 'Carta certificada'
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.nombre', 'Intimación formal')
            ->assertJsonPath('data.estado', 'activo');

        $id = $response->json('data.id');

        $this->putJson("/api/tipos-accion/{$id}", [
            'nombre' => 'Intimación por carta',
            'descripcion' => null
        ])->assertOk()
            ->assertJsonPath('data.nombre', 'Intimación por carta');

        $this->assertDatabaseHas('tipos_accion', [
            'nombre' => 'Intimación por carta'
        ]);
    }

    public function test_el_nombre_es_obligatorio_y_unico(): void
    {
        TipoAccion::factory()->create(['nombre' => 'Clearing de informes']);

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $this->postJson('/api/tipos-accion', ['nombre' => 'Clearing de informes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nombre');

        $this->postJson('/api/tipos-accion', [])
            ->assertJsonValidationErrors('nombre');

        $tipo = TipoAccion::factory()->create(['nombre' => 'Test']);

        $this->putJson("/api/tipos-accion/{$tipo->id}", ['nombre' => 'Test'])
            ->assertOk();
    }

    public function test_la_baja_es_logica_y_conserva_las_acciones(): void
    {
        $tipo = TipoAccion::factory()->create();

        $deuda = Deuda::factory()->create();

        Accion::create([
            'deuda_id' => $deuda->id,
            'tipo_accion_id' => $tipo->id,
            'fecha_hora' => now(),
            'estado' => 'REGISTRADA'
        ]);

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $this->deleteJson("/api/tipos-accion/{$tipo->id}")->assertNoContent();

        $this->assertDatabaseHas('tipos_accion', [
            'id' => $tipo->id,
            'estado' => 'inactivo'
        ]);

        $this->assertDatabaseCount('acciones', 1);

        $this->getJson('/api/tipos-accion')
            ->assertJsonPath('data.0.estado', 'inactivo')
            ->assertJsonPath('data.0.cantidad_acciones', 1);
    }

    public function test_sincronizar_segmentos_es_idempotente(): void
    {
        $temprana = RangoMora::factory()->temprana()->create();
        $inicial = RangoMora::factory()->inicial()->create();
        $canal = Canal::factory()->create(['nombre' => 'WhatsApp']);

        $tipo = TipoAccion::factory()->create();

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $response = $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => [
                ['rango_mora_id' => $temprana->id, 'canal_id' => $canal->id],
                ['rango_mora_id' => $inicial->id, 'canal_id' => null]
            ]
        ]);

        $response->assertOk();
        $this->assertDatabaseCount('configuracion_accion_mora', 2);
        $response->assertJsonCount(2, 'data.segmentos');

        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => [
                ['rango_mora_id' => $temprana->id, 'canal_id' => $canal->id],
                ['rango_mora_id' => $inicial->id, 'canal_id' => null]
            ]
        ])->assertOk();

        $this->assertDatabaseCount('configuracion_accion_mora', 2);

        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => [
                ['rango_mora_id' => $inicial->id, 'canal_id' => null]
            ]
        ])->assertOk();

        $this->assertDatabaseCount('configuracion_accion_mora', 1);

        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => []
        ])->assertOk();

        $this->assertDatabaseCount('configuracion_accion_mora', 0);
    }

    public function test_sincronizar_rechaza_pares_repetidos_y_segmentos_inexistentes(): void
    {
        $temprana = RangoMora::factory()->temprana()->create();
        $canal = Canal::factory()->create(['nombre' => 'WhatsApp']);

        $tipo = TipoAccion::factory()->create();

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => [
                ['rango_mora_id' => $temprana->id, 'canal_id' => $canal->id],
                ['rango_mora_id' => $temprana->id, 'canal_id' => $canal->id]
            ]
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('configuraciones');

        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => [
                ['rango_mora_id' => 999999, 'canal_id' => null]
            ]
        ])->assertJsonValidationErrors('configuraciones.0.rango_mora_id');
    }

    public function test_los_catalogos_devuelven_segmentos_y_canales_activos(): void
    {
        $temprana = RangoMora::factory()->temprana()->create();
        $inicial = RangoMora::factory()->inicial()->create();
        $tardia = RangoMora::factory()->tardia()->create(['activo' => false]);

        $email = Canal::factory()->create(['nombre' => 'Email', 'activo' => true]);
        $sms = Canal::factory()->create(['nombre' => 'SMS', 'activo' => false]);

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));

        $response = $this->getJson('/api/tipos-accion/catalogos');

        $response->assertOk()
            ->assertJsonCount(2, 'segmentos')
            ->assertJsonPath('segmentos.0.nombre', 'Temprana')
            ->assertJsonCount(1, 'canales')
            ->assertJsonPath('canales.0.nombre', 'Email');
    }

    #[Group('GES-02')]
    public function test_acciones_disponibles_segun_el_segmento(): void
    {
        $this->seed(\Database\Seeders\ClasificacionesMoraSeeder::class);
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $temprana = RangoMora::factory()->temprana()->create();
        $inicial = RangoMora::factory()->inicial()->create();

        $sucive = Fuente::factory()->create(['nombre' => 'SUCIVE']);

        $deuda = Deuda::factory()->create([
            'rango_mora_id' => $temprana->id,
            'fecha_primera_vencida' => now('America/Montevideo')->subDays(20)->toDateString(),
            'tributo_id' => null,
            'fuente_id' => $sucive->id
        ]);

        $tipo1 = TipoAccion::factory()->create(['nombre' => 'Recordatorio por WhatsApp']);
        $tipo2 = TipoAccion::factory()->create(['nombre' => 'Promoción del débito automático']);
        $tipo3 = TipoAccion::factory()->create(['nombre' => 'Tipo inactivo', 'estado' => 'inactivo']);
        $tipo4 = TipoAccion::factory()->create(['nombre' => 'Deshabilitado']);
        $tipo5 = TipoAccion::factory()->create(['nombre' => 'Vencido']);
        $tipo6 = TipoAccion::factory()->create(['nombre' => 'Futuro']);
        $tipo7 = TipoAccion::factory()->create(['nombre' => 'Canal inactivo']);

        $canal = Canal::factory()->create(['nombre' => 'WhatsApp', 'activo' => true]);
        $sms = Canal::factory()->create(['nombre' => 'SMS', 'activo' => false]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo1->id,
            'canal_id' => $canal->id,
            'habilitado' => true
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo2->id,
            'canal_id' => null,
            'habilitado' => true
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo3->id,
            'canal_id' => null,
            'habilitado' => true
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo4->id,
            'canal_id' => null,
            'habilitado' => false
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo5->id,
            'canal_id' => null,
            'habilitado' => true,
            'fecha_hasta' => now('America/Montevideo')->subDay()->toDateString()
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo6->id,
            'canal_id' => null,
            'habilitado' => true,
            'fecha_desde' => now('America/Montevideo')->addDay()->toDateString()
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $temprana->id,
            'tipo_accion_id' => $tipo7->id,
            'canal_id' => $sms->id,
            'habilitado' => true
        ]);

        ConfiguracionAccionMora::factory()->create([
            'rango_mora_id' => $inicial->id,
            'tipo_accion_id' => TipoAccion::factory()->create(['nombre' => 'Intimación formal'])->id,
            'canal_id' => null,
            'habilitado' => true
        ]);

        $response = $this->getJson("/api/deudas/{$deuda->id}/acciones-disponibles");

        $response->assertOk()
            ->assertJsonPath('segmento.nombre', 'Temprana')
            ->assertJsonCount(2, 'acciones')
            ->assertJsonPath('acciones.0.nombre', 'Promoción del débito automático')
            ->assertJsonPath('acciones.0.canal', null)
            ->assertJsonPath('acciones.1.nombre', 'Recordatorio por WhatsApp')
            ->assertJsonPath('acciones.1.canal.nombre', 'WhatsApp');
    }

    #[Group('GES-02')]
    public function test_deuda_sin_segmento_no_tiene_acciones(): void
    {
        $deuda = Deuda::factory()->create(['rango_mora_id' => null]);

        $this->actingAs($this->usuarioCon('ver_cartera'));

        $response = $this->getJson("/api/deudas/{$deuda->id}/acciones-disponibles");

        $response->assertOk()
            ->assertJsonPath('segmento', null)
            ->assertJsonCount(0, 'acciones')
            ->assertJsonPath('message', 'La deuda todavía no tiene un segmento de mora asignado.');
    }
}
