<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use App\Services\Seguridad\CatalogoPermisos;
use Database\Seeders\AuthSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class RolesPermisosTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/configuracion/roles-permisos';

    private function admin(): User
    {
        $this->seed(AuthSeeder::class);
        $admin = User::where('email', 'silvana.pereyra@imsj.gub.uy')->firstOrFail();
        $this->actingAs($admin);

        return $admin;
    }

    private function datos(): array
    {
        $matriz = $this->getJson(self::URL)->assertOk()->json('data');

        return ['version' => $matriz['version'], 'roles' => array_values(array_map(
            fn ($rol) => ['id' => $rol['id'], 'permisos' => $rol['permisos']],
            array_filter($matriz['roles'], fn ($rol) => ! $rol['protegido']),
        ))];
    }

    #[Group('AUTH-03')]
    public function test_lectura_y_escritura_son_exclusivas_de_administrador(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL, [])->assertUnauthorized();
        $this->actingAs($this->usuarioCon('administrar_roles_permisos'));
        $this->getJson(self::URL)->assertForbidden();
        $this->putJson(self::URL, [])->assertForbidden();
        $admin = $this->admin();
        $respuesta = $this->getJson(self::URL)->assertOk()->assertJsonCount(4, 'data.roles');
        $this->assertSame(array_keys(CatalogoPermisos::todos()), $respuesta->json('data.permisos.*.nombre'));
        $admin->forceFill(['debe_cambiar_password' => true])->save();
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_guardado_audita_cambios_y_rechaza_version_obsoleta_sin_sobrescribir(): void
    {
        $this->admin();
        $datos = $this->datos();
        $original = $datos;
        $datos['roles'][0]['permisos'] = [];
        $respuesta = $this->putJson(self::URL, $datos)->assertOk();
        $this->assertNotSame($datos['version'], $respuesta->json('data.version'));
        $this->assertSame(0, Rol::findOrFail($datos['roles'][0]['id'])->permisos()->count());
        $registro = Auditoria::where('entidad', 'rol')->sole();
        $this->assertSame([], $registro->valores_despues['permisos']);
        $this->putJson(self::URL, $original)->assertStatus(409);
        $this->assertSame(0, Rol::findOrFail($datos['roles'][0]['id'])->permisos()->count());
        $this->assertSame(1, Auditoria::count());
        $actual = $this->datos();
        $this->putJson(self::URL, $actual)->assertOk()->assertJsonPath('data.version', $actual['version']);
        $this->assertSame(1, Auditoria::count());
    }

    public function test_no_permite_modificar_administrador_delegar_protegidos_ni_roles_incompletos(): void
    {
        $admin = $this->admin();
        $datos = $this->datos();
        $adminId = Rol::where('nombre', 'ADMINISTRADOR')->value('id');
        $invalido = $datos;
        $invalido['roles'][0]['id'] = $adminId;
        $this->putJson(self::URL, $invalido)->assertUnprocessable();
        foreach (['administrar_usuarios', 'administrar_roles_permisos', 'inventado'] as $permiso) {
            $invalido = $datos;
            $invalido['roles'][0]['permisos'][] = $permiso;
            $this->putJson(self::URL, $invalido)->assertUnprocessable();
        }
        $invalido = $datos;
        $invalido['roles'][0]['id'] = $invalido['roles'][1]['id'];
        $this->putJson(self::URL, $invalido)->assertUnprocessable();
        array_pop($invalido['roles']);
        $this->putJson(self::URL, $invalido)->assertUnprocessable();
        $this->assertTrue($admin->tienePermiso('administrar_roles_permisos'));
        $this->assertSame(0, Auditoria::count());
    }

    public function test_union_de_roles_y_permisos_cambian_sin_nuevo_inicio_de_sesion(): void
    {
        $admin = $this->admin();
        $analista = Rol::where('nombre', 'ANALISTA')->firstOrFail();
        $aprobador = Rol::where('nombre', 'APROBADOR')->firstOrFail();
        $usuario = User::where('email', 'martin.cabrera@imsj.gub.uy')->firstOrFail();
        $usuario->roles()->sync([$analista->id, $aprobador->id]);
        $datos = $this->datos();
        foreach ($datos['roles'] as &$rol) {
            if ($rol['id'] === $analista->id) {
                $rol['permisos'] = ['ver_cartera'];
            }
        }
        unset($rol);
        $this->putJson(self::URL, $datos)->assertOk();
        $this->actingAs($usuario);
        $this->getJson('/api/auditoria')->assertOk(); // Conservado por Aprobador.
        $this->getJson('/api/me')->assertOk()->assertJsonFragment(['validar_acciones']);
        $this->assertFalse($usuario->tienePermiso('registrar_acciones'));
        $this->actingAs($admin);
        $datos = $this->datos();
        foreach ($datos['roles'] as &$rol) {
            $rol['permisos'] = ['ver_cartera'];
        }
        unset($rol);
        $this->putJson(self::URL, $datos)->assertOk();
        $this->actingAs($usuario);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('permisos', ['ver_cartera']);
        $this->getJson('/api/auditoria')->assertForbidden();
        $this->assertSame(0, $usuario->version_sesion);
    }

    public function test_fallo_de_auditoria_revierte_toda_la_matriz(): void
    {
        $this->admin();
        $datos = $this->datos();
        $original = $datos;
        foreach ($datos['roles'] as &$rol) {
            $rol['permisos'] = [];
        }
        unset($rol);
        $this->mock(Auditor::class, fn ($mock) => $mock->shouldReceive('registrar')->andThrow(new RuntimeException('Fallo de prueba')));
        $this->putJson(self::URL, $datos)->assertStatus(500);
        $this->assertSame($original, $this->datos());
    }

    public function test_seeder_no_revierte_matriz_editada(): void
    {
        $this->admin();
        $datos = $this->datos();
        foreach ($datos['roles'] as &$rol) {
            $rol['permisos'] = [];
        }
        unset($rol);
        $version = $this->putJson(self::URL, $datos)->assertOk()->json('data.version');
        $this->seed(AuthSeeder::class);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.version', $version);
    }
}
