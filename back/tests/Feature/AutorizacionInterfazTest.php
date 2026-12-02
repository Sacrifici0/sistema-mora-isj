<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\Rol;
use App\Services\Seguridad\CatalogoPermisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class AutorizacionInterfazTest extends TestCase
{
    use RefreshDatabase;

    #[Group('AUTH-03')]
    public function test_un_lector_no_puede_mutar_gestiones_con_llamadas_directas(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $accion = Accion::factory()->create(['estado' => 'REGISTRADA']);
        $this->actingAs($usuario);
        $this->getJson('/api/gestiones/'.$accion->id)->assertOk();
        $this->postJson('/api/gestiones', [])->assertForbidden();
        $this->patchJson('/api/gestiones/'.$accion->id, [])->assertForbidden();
        $this->postJson('/api/gestiones/'.$accion->id.'/validar')->assertForbidden();
        $this->postJson('/api/gestiones/'.$accion->id.'/observar', ['observacion' => 'Prueba'])->assertForbidden();
        $this->assertSame('REGISTRADA', $accion->refresh()->estado);
    }

    #[Group('GES-02')]
    public function test_registrar_no_concede_validar_y_revocar_se_aplica_en_la_siguiente_peticion(): void
    {
        $usuario = $this->usuarioCon('registrar_acciones');
        $accion = Accion::factory()->create(['estado' => 'REGISTRADA']);
        $this->actingAs($usuario);
        $this->getJson('/api/canales')->assertOk();
        $this->postJson('/api/gestiones/'.$accion->id.'/validar')->assertForbidden();
        $usuario->roles()->firstOrFail()->permisos()->detach();
        $this->getJson('/api/canales')->assertForbidden();
        $this->patchJson('/api/gestiones/'.$accion->id, [])->assertForbidden();
    }

    public function test_perfil_expone_capacidades_administrativas_efectivas(): void
    {
        $usuario = $this->usuarioCon('administrar_usuarios', 'administrar_roles_permisos');
        $this->actingAs($usuario)->getJson('/api/me')->assertOk()->assertJsonPath('permisos', []);
        $admin = Rol::create(['nombre' => 'ADMINISTRADOR']);
        $usuario->roles()->sync([$admin->id]);
        $todos = array_keys(CatalogoPermisos::todos());
        $this->assertEqualsCanonicalizing($todos, $this->getJson('/api/me')->assertOk()->json('permisos'));
        $roles = $this->getJson('/api/configuracion/roles-permisos')->assertOk()->json('data.roles');
        $this->assertEqualsCanonicalizing($todos, collect($roles)->firstWhere('id', $admin->id)['permisos']);
        foreach ($todos as $permiso) {
            $this->assertTrue($usuario->can($permiso), $permiso);
        }
    }
}
