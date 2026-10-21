<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Canal;
use App\Models\Fuente;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use App\Services\Auditoria\Auditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuditoriaRegistroTest extends TestCase
{
    use RefreshDatabase;

    public function test_crear_un_tipo_de_accion_queda_auditado(): void
    {
        $usuario = $this->usuarioCon('administrar_tipos_accion');
        $this->actingAs($usuario);
        $id = $this->postJson('/api/tipos-accion', ['nombre' => 'Intimación formal'])
            ->assertCreated()
            ->json('data.id');

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::CREAR)
            ->sole();

        $this->assertSame($usuario->id, $registro->user_id);
        $this->assertSame('tipo_accion', $registro->entidad);
        $this->assertSame($id, $registro->entidad_id);
        $this->assertNull($registro->valores_antes);
        $this->assertSame('Intimación formal', $registro->valores_despues['nombre']);
    }

    public function test_editar_un_tipo_de_accion_guarda_antes_y_despues(): void
    {
        $tipo = TipoAccion::factory()->create(['nombre' => 'Carta']);
        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));
        $this->putJson("/api/tipos-accion/{$tipo->id}", ['nombre' => 'Carta certificada'])
            ->assertOk();

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::ACTUALIZAR)
            ->sole();

        $this->assertSame('Carta', $registro->valores_antes['nombre']);
        $this->assertSame('Carta certificada', $registro->valores_despues['nombre']);
    }

    public function test_dar_de_baja_un_tipo_de_accion_queda_auditado(): void
    {
        $tipo = TipoAccion::factory()->create();
        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));
        $this->deleteJson("/api/tipos-accion/{$tipo->id}")
            ->assertNoContent();

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::ELIMINAR)
            ->sole();

        $this->assertSame('inactivo', $registro->valores_despues['estado']);
    }

    public function test_cambiar_los_segmentos_queda_auditado(): void
    {
        $tipo = TipoAccion::factory()->create();
        $rango = RangoMora::factory()->create(['nombre' => 'Temprana']);
        $canal = Canal::factory()->create(['nombre' => 'SMS']);

        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));
        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", [
            'configuraciones' => [['rango_mora_id' => $rango->id, 'canal_id' => $canal->id], ['rango_mora_id' => $rango->id]],
        ])->assertOk();

        $registro = Auditoria::query()
            ->where('accion', 'segmentos')
            ->sole();

        $this->assertSame(Auditor::ACTUALIZAR, $registro->tipo_operacion);
        $this->assertSame([], $registro->valores_antes['segmentos']);
        // Nombres legibles, no ids: «Cualquier canal» cuando no hay canal (canal_id nulo).
        $this->assertSame(['Temprana · Cualquier canal', 'Temprana · SMS'], $registro->valores_despues['segmentos']);
    }

    public function test_guardar_sin_cambios_no_deja_registro(): void
    {
        $tipo = TipoAccion::factory()->create(['nombre' => 'Carta']);
        $rango = RangoMora::factory()->create();
        $this->actingAs($this->usuarioCon('administrar_tipos_accion'));
        $segmentos = ['configuraciones' => [['rango_mora_id' => $rango->id]]];

        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", $segmentos)->assertOk();
        $this->putJson("/api/tipos-accion/{$tipo->id}/segmentos", $segmentos)->assertOk();
        $this->putJson("/api/tipos-accion/{$tipo->id}", ['nombre' => 'Carta'])->assertOk();

        $this->assertSame(1, Auditoria::query()->count());
    }

    public function test_un_ingreso_exitoso_queda_auditado(): void
    {
        $usuario = $this->usuarioCon();
        $this->postJson('/api/login', [
            'email' => $usuario->email,
            'password' => 'secreta123',
        ], [
            'Referer' => 'http://localhost',
            'Origin' => 'http://localhost',
        ])->assertOk();

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::INICIAR_SESION)
            ->sole();

        $this->assertSame($usuario->id, $registro->user_id);
        $this->assertSame(Auditor::EXITOSA, $registro->resultado);
    }

    public function test_un_ingreso_fallido_no_guarda_el_email_ni_la_contrasena(): void
    {
        $usuario = $this->usuarioCon();
        $this->postJson('/api/login', [
            'email' => $usuario->email,
            'password' => 'incorrecta',
        ], [
            'Referer' => 'http://localhost',
            'Origin' => 'http://localhost',
        ])->assertStatus(422);

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::INICIAR_SESION)
            ->sole();

        $this->assertSame(Auditor::FALLIDA, $registro->resultado);
        // El actor es desconocido: la cuenta intentada queda como registro afectado.
        $this->assertNull($registro->user_id);
        $this->assertSame($usuario->id, $registro->entidad_id);
        $this->assertNull($registro->valores_antes);
        $this->assertNull($registro->valores_despues);
        $this->assertStringNotContainsString($usuario->email, json_encode($registro->getAttributes()));
    }

    public function test_un_ingreso_con_email_inexistente_queda_sin_usuario(): void
    {
        $this->postJson('/api/login', [
            'email' => 'nadie@test.uy',
            'password' => 'x',
        ], [
            'Referer' => 'http://localhost',
            'Origin' => 'http://localhost',
        ])->assertStatus(422);

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::INICIAR_SESION)
            ->sole();

        $this->assertNull($registro->user_id);
        $this->assertSame(Auditor::FALLIDA, $registro->resultado);
    }

    public function test_cerrar_sesion_queda_auditado(): void
    {
        $usuario = $this->usuarioCon();
        $this->actingAs($usuario);
        $this->postJson('/api/logout', [], [
            'Referer' => 'http://localhost',
            'Origin' => 'http://localhost',
        ])->assertOk();

        $registro = Auditoria::query()
            ->where('tipo_operacion', Auditor::CERRAR_SESION)
            ->sole();

        $this->assertSame($usuario->id, $registro->user_id);
    }

    public function test_el_login_limita_los_intentos(): void
    {
        $encabezados = ['Referer' => 'http://localhost', 'Origin' => 'http://localhost'];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'nadie@test.uy', 'password' => 'x'], $encabezados)->assertStatus(422);
        }

        $this->postJson('/api/login', ['email' => 'nadie@test.uy', 'password' => 'x'], $encabezados)->assertStatus(429);
        $this->assertSame(10, Auditoria::query()->count());
    }

    public function test_probar_la_sincronizacion_queda_auditada(): void
    {
        $this->configurarInstitucional();
        Http::fake(['*' => Http::response(['data' => [], 'meta' => ['total' => 0]], 200)]);
        Fuente::create(['nombre' => 'GeoPagos', 'tipo' => 'externa']);

        $this->actingAs($this->usuarioCon('sincronizar'))->postJson('/api/sincronizacion/probar')->assertOk();

        $registro = Auditoria::query()->where('tipo_operacion', Auditor::SINCRONIZAR)->sole();
        $this->assertSame(Auditor::EXITOSA, $registro->resultado);
        $this->assertSame('probar', $registro->accion);
    }

    public function test_una_sincronizacion_sin_conexion_queda_auditada_como_fallida(): void
    {
        $this->configurarInstitucional();
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->actingAs($this->usuarioCon('sincronizar'))->postJson('/api/sincronizacion/probar')->assertStatus(504);

        $registro = Auditoria::query()->where('tipo_operacion', Auditor::SINCRONIZAR)->sole();
        $this->assertSame(Auditor::FALLIDA, $registro->resultado);
        $this->assertDatabaseHas('sincronizaciones', ['estado' => 'error']);
    }

    private function configurarInstitucional(): void
    {
        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario',
            'services.institucional.password' => 'secreta',
        ]);
    }
}
