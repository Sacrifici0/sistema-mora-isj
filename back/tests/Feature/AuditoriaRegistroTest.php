<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Canal;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use App\Services\Auditoria\Auditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class AuditoriaRegistroTest extends TestCase
{
    use RefreshDatabase;

    #[Group('AUD-01')]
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

    #[Group('AUD-01')]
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

    #[Group('AUD-01')]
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

    #[Group('AUD-01')]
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

    public function test_ingresar_y_cerrar_sesion_no_se_auditan(): void
    {
        $usuario = $this->usuarioCon();
        $encabezados = ['Referer' => 'http://localhost', 'Origin' => 'http://localhost'];
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'incorrecta'], $encabezados)->assertStatus(422);
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'secreta123'], $encabezados)->assertOk();
        $this->postJson('/api/logout', [], $encabezados)->assertOk();

        $this->assertSame(0, Auditoria::query()->count());
    }

    public function test_el_login_limita_los_intentos(): void
    {
        $encabezados = ['Referer' => 'http://localhost', 'Origin' => 'http://localhost'];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'nadie@test.uy', 'password' => 'x'], $encabezados)->assertStatus(422);
        }

        $this->postJson('/api/login', ['email' => 'nadie@test.uy', 'password' => 'x'], $encabezados)->assertStatus(429);
        $this->assertSame(0, Auditoria::query()->count());
    }

}
