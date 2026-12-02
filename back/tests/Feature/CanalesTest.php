<?php

namespace Tests\Feature;

use App\Models\Canal;
use App\Models\ConfiguracionAccionMora;
use App\Models\RangoMora;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanalesTest extends TestCase
{
    use RefreshDatabase;

    private const RUTA = '/api/configuracion/canales';

    public function test_catalogo_administrativo_y_selector_operativo(): void
    {
        $this->actingAs($this->usuarioCon('administrar_canales', 'registrar_acciones'));
        $this->getJson('/api/tipos-accion')->assertForbidden();
        $id = $this->postJson(self::RUTA, ['nombre' => 'Presencial'])->assertCreated()->json('id');
        $this->postJson(self::RUTA, ['nombre' => ' presencial '])->assertJsonValidationErrors('nombre');
        $url = self::RUTA.'/'.$id;
        $this->patchJson($url, ['nombre' => 'Visita'])->assertOk();
        $this->patchJson($url, ['activo' => false])->assertOk();
        $this->getJson(self::RUTA)->assertJsonFragment(['nombre' => 'Visita', 'activo' => false]);
        $this->getJson('/api/canales')->assertJsonMissing(['id' => $id]);
        $this->patchJson($url, ['activo' => true])->assertOk();
        $this->getJson('/api/canales')->assertJsonFragment(['nombre' => 'Visita']);

        $this->actingAs($this->usuarioCon('administrar_tipos_accion', 'registrar_acciones'));
        $this->getJson('/api/canales')->assertOk();
        $this->getJson(self::RUTA)->assertForbidden();
        $this->postJson(self::RUTA, ['nombre' => 'Otro'])->assertForbidden();
        $this->patchJson($url, ['activo' => false])->assertForbidden();
    }

    public function test_desactivar_exige_reasignar_configuracion_habilitada(): void
    {
        $this->actingAs($this->usuarioCon('administrar_canales'));
        $canal = Canal::factory()->create(['activo' => true]);
        $config = ConfiguracionAccionMora::factory()->create([
            'canal_id' => $canal->id,
            'rango_mora_id' => RangoMora::factory()->temprana(),
        ]);
        $respuesta = $this->patchJson(self::RUTA.'/'.$canal->id, ['activo' => false])->assertJsonValidationErrors('activo');
        $this->assertStringContainsString($config->tipoAccion->nombre, $respuesta->json('errors.activo.0'));
        $this->assertTrue($canal->fresh()->activo);
    }
}
