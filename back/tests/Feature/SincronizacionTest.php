<?php

namespace Tests\Feature;

use App\Models\Fuente;
use App\Models\Sincronizacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SincronizacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario',
            'services.institucional.password' => 'secreta',
        ]);
    }

    public function test_la_sincronizacion_exige_sesion(): void
    {
        $this->getJson('/api/sincronizacion/estado')->assertUnauthorized();
        $this->postJson('/api/sincronizacion/probar')->assertUnauthorized();
    }

    public function test_el_estado_exige_el_permiso_ver_sincronizacion(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/sincronizacion/estado')
            ->assertForbidden();
    }

    public function test_el_estado_devuelve_historial_vacio_al_principio(): void
    {
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion/estado')
            ->assertOk()
            ->assertJsonPath('ultima_exitosa', null)
            ->assertJsonCount(0, 'historial');
    }

    public function test_probar_registra_la_conexion_exitosa(): void
    {
        Http::fake([
            '*' => Http::response(['data' => [['CM' => 1], ['CM' => 2]], 'meta' => ['total' => 2]], 200),
        ]);

        Fuente::create(['nombre' => 'GeoPagos', 'tipo' => 'externa']);

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/probar')
            ->assertOk()
            ->assertJsonPath('sincronizacion.estado', 'ok')
            ->assertJsonPath('sincronizacion.origen', 'GeoPagos')
            ->assertJsonPath('sincronizacion.cantidad_registros', 2);

        $this->assertDatabaseHas('sincronizaciones', [
            'estado' => 'ok',
            'cantidad_registros' => 2,
            'endpoint' => 'facturas/canceladas',
        ]);
    }

    public function test_probar_registra_el_error_sin_filtrar_el_cuerpo(): void
    {
        Http::fake([
            '*' => Http::response(['message' => 'Credenciales invalidas o ausentes.'], 401),
        ]);

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/probar')
            ->assertStatus(502)
            // 'message' es la clave que lee front/src/shared/api/http.ts
            ->assertJsonPath('message', 'La API institucional respondió con error.');

        $this->assertDatabaseHas('sincronizaciones', [
            'estado' => 'error',
            'detalle_error' => 'HTTP 401',
        ]);

        $this->assertStringNotContainsString(
            'Credenciales',
            (string) Sincronizacion::first()->detalle_error
        );
    }

    public function test_probar_avisa_cuando_falta_configuracion(): void
    {
        config(['services.institucional.password' => null]);

        Http::fake();

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/probar')
            ->assertStatus(503);

        $this->assertDatabaseHas('sincronizaciones', [
            'estado' => 'error',
        ]);
    }

    public function test_el_historial_expone_el_origen_guardado_y_tolera_fuente_ausente(): void
    {
        foreach (['GeoPagos', 'GeoPat', null] as $indice => $origen) {
            $fuente = $origen ? Fuente::create(['nombre' => $origen, 'tipo' => 'externa']) : null;
            Sincronizacion::create([
                'fuente_id' => $fuente?->id,
                'fecha_inicio' => now()->subMinutes($indice),
                'fecha_fin' => now()->subMinutes($indice),
                'estado' => 'ok',
            ]);
        }

        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion/estado')
            ->assertOk()
            ->assertJsonPath('ultima_exitosa.origen', 'GeoPagos')
            ->assertJsonPath('historial.0.origen', 'GeoPagos')
            ->assertJsonPath('historial.1.origen', 'GeoPat')
            ->assertJsonPath('historial.2.origen', null);
    }
}
