<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use App\Services\Seguridad\UsuariosService;
use Database\Seeders\AuthSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UsuariosApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/configuracion/usuarios';

    private function admin(): User
    {
        $this->seed(AuthSeeder::class);
        $usuario = User::where('email', 'silvana.pereyra@imsj.gub.uy')->firstOrFail();
        $this->actingAs($usuario);

        return $usuario;
    }

    private function datos(): array
    {
        return [
            'nombre' => 'Nueva persona', 'email' => 'nueva@ejemplo.uy', 'password' => 'TemporalSegura123',
            'roles' => Rol::whereIn('nombre', ['ANALISTA', 'APROBADOR'])->pluck('id')->all(),
        ];
    }

    public function test_todos_los_endpoints_exigen_administrador_real(): void
    {
        $this->seed(AuthSeeder::class);
        $id = User::firstOrFail()->id;
        $rutas = [['GET', ''], ['GET', '/roles'], ['GET', "/$id"], ['POST', ''], ['PUT', "/$id"], ['PATCH', "/$id/estado"], ['PUT', "/$id/password"]];
        foreach ($rutas as [$metodo, $ruta]) {
            $this->json($metodo, self::URL.$ruta)->assertUnauthorized();
        }
        $this->actingAs($this->usuarioCon('administrar_usuarios'));
        foreach ($rutas as [$metodo, $ruta]) {
            $this->json($metodo, self::URL.$ruta)->assertForbidden();
        }
        $admin = $this->admin();
        $admin->forceFill(['debe_cambiar_password' => true])->save();
        $this->getJson(self::URL)->assertForbidden();
        $admin->forceFill(['debe_cambiar_password' => false, 'estado' => 'inactivo'])->save();
        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_alta_multirrol_edicion_y_respuestas_sin_secretos(): void
    {
        $this->admin();
        $respuesta = $this->postJson(self::URL, $this->datos())->assertCreated()
            ->assertJsonPath('data.debe_cambiar_password', true)->assertJsonCount(2, 'data.roles');
        $id = $respuesta->json('data.id');
        $usuario = User::findOrFail($id);
        $this->assertTrue(Hash::check('TemporalSegura123', $usuario->password));
        $this->assertTrue($usuario->tienePermiso('registrar_acciones'));
        $this->assertTrue($usuario->tienePermiso('validar_acciones'));
        $hash = $usuario->password;
        $edicion = ['nombre' => 'Nombre editado', 'email' => 'EDITADO@ejemplo.uy', 'roles' => [Rol::where('nombre', 'NOTIFICADOR')->value('id')]];
        $this->putJson(self::URL."/$id", $edicion)->assertOk()->assertJsonPath('data.email', 'editado@ejemplo.uy');
        $this->assertSame($hash, $usuario->refresh()->password);
        $this->assertFalse($usuario->tienePermiso('validar_acciones'));
        foreach ([self::URL, self::URL."/$id"] as $ruta) {
            $json = $this->getJson($ruta)->assertOk()->getContent();
            foreach (['TemporalSegura123', $hash, 'remember_token', 'version_sesion', '"password"'] as $secreto) {
                $this->assertStringNotContainsString($secreto, $json);
            }
        }
        $this->assertSame(2, Auditoria::where('entidad', 'usuario')->where('entidad_id', $id)->count());
        $this->assertStringNotContainsString('TemporalSegura123', Auditoria::all()->toJson());
        $this->putJson(self::URL."/$id", $edicion)->assertOk();
        $this->assertSame(2, Auditoria::where('entidad_id', $id)->count());
    }

    public function test_validaciones_no_permiten_duplicados_roles_invalidos_ni_campos_internos(): void
    {
        $this->admin();
        $base = $this->datos();
        foreach ([
            ['roles' => []], ['roles' => [999999]], ['roles' => [$base['roles'][0], $base['roles'][0]]],
            ['password' => 'corta'], ['email' => 'no-es-correo'], ['debe_cambiar_password' => false],
            ['estado' => 'inactivo'], ['version_sesion' => 10],
        ] as $cambio) {
            $this->postJson(self::URL, array_replace($base, $cambio))->assertUnprocessable();
        }
        $this->postJson(self::URL, array_replace($base, ['email' => 'SILVANA.PEREYRA@IMSJ.GUB.UY']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 4);
        $this->assertSame(0, Auditoria::count());
    }

    public function test_busqueda_filtros_catalogo_y_paginacion(): void
    {
        $this->admin();
        $this->getJson(self::URL.'?q=Silvana&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.nombre', 'Silvana Pereyra');
        $rol = Rol::where('nombre', 'ANALISTA')->value('id');
        $this->getJson(self::URL."?rol_id=$rol&estado=activo")->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::URL.'?estado=inactivo')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL.'/roles')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson(self::URL.'?per_page=101')->assertUnprocessable();
        $this->getJson(self::URL.'/999999')->assertNotFound();
    }

    public function test_no_puede_desactivarse_ni_quitarse_rol_administrador(): void
    {
        $admin = $this->admin();
        $this->patchJson(self::URL."/$admin->id/estado", ['estado' => 'inactivo'])->assertUnprocessable();
        $this->putJson(self::URL."/$admin->id", [
            'nombre' => $admin->name, 'email' => $admin->email, 'roles' => $this->datos()['roles'],
        ])->assertUnprocessable();
        $this->assertTrue($admin->refresh()->tienePermiso('administrar_usuarios'));
        $this->assertSame('activo', $admin->estado);
        $this->assertSame(1, User::where('estado', 'activo')->whereHas('roles', fn ($q) => $q->where('nombre', 'ADMINISTRADOR'))->count());
    }

    public function test_estado_restablecimiento_y_reactivacion_conservan_roles_y_revocan_sesiones(): void
    {
        $this->admin();
        $usuario = User::where('email', 'martin.cabrera@imsj.gub.uy')->firstOrFail();
        $roles = $usuario->roles()->pluck('roles.id')->all();
        $usuario->createToken('sesion');
        $this->putJson(self::URL."/$usuario->id/password", ['password' => 'NuevaTemporal123'])->assertOk()->assertJsonPath('data.debe_cambiar_password', true);
        $this->assertTrue(Hash::check('NuevaTemporal123', $usuario->refresh()->password));
        $this->assertSame(1, $usuario->version_sesion);
        $this->assertSame(0, $usuario->tokens()->count());
        $this->patchJson(self::URL."/$usuario->id/estado", ['estado' => 'inactivo'])->assertOk();
        $this->assertSame(2, $usuario->refresh()->version_sesion);
        $this->patchJson(self::URL."/$usuario->id/estado", ['estado' => 'inactivo'])->assertOk();
        $this->assertSame(2, $usuario->refresh()->version_sesion);
        $this->patchJson(self::URL."/$usuario->id/estado", ['estado' => 'activo'])->assertOk();
        $this->assertSame($roles, $usuario->roles()->pluck('roles.id')->all());
        $this->assertSame(2, $usuario->refresh()->version_sesion);
        $this->assertSame(3, Auditoria::where('entidad_id', $usuario->id)->count());
    }

    public function test_actor_revocado_no_puede_completar_operacion_con_identidad_obsoleta(): void
    {
        $admin = $this->admin();
        $segundo = $this->postJson(self::URL, array_replace($this->datos(), [
            'roles' => [Rol::where('nombre', 'ADMINISTRADOR')->value('id')],
        ]))->assertCreated()->json('data.id');
        $otro = User::findOrFail($segundo);
        $otro->forceFill(['debe_cambiar_password' => false])->save();
        $servicio = app(UsuariosService::class);
        $servicio->guardar($admin, $otro->id, ['nombre' => $otro->name, 'email' => $otro->email, 'roles' => $this->datos()['roles']]);
        try {
            $servicio->estado($otro, $admin->id, 'inactivo');
            $this->fail('Un actor revocado no puede desactivar al administrador restante.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame('activo', $admin->refresh()->estado);
    }

    public function test_fallo_de_auditoria_revierte_usuario_y_roles(): void
    {
        $this->admin();
        $this->mock(Auditor::class, fn ($mock) => $mock->shouldReceive('registrar')->once()->andThrow(new RuntimeException('Fallo de prueba')));
        $this->postJson(self::URL, $this->datos())->assertStatus(500);
        $this->assertDatabaseMissing('users', ['email' => 'nueva@ejemplo.uy']);
        $this->assertDatabaseCount('rol_user', 4);
    }

    public function test_fallo_de_auditoria_revierte_restablecimiento_y_revocacion(): void
    {
        $this->admin();
        $usuario = User::where('email', 'martin.cabrera@imsj.gub.uy')->firstOrFail();
        $hash = $usuario->password;
        $usuario->createToken('sesion');
        $this->mock(Auditor::class, fn ($mock) => $mock->shouldReceive('registrar')->once()->andThrow(new RuntimeException('Fallo de prueba')));
        $this->putJson(self::URL."/$usuario->id/password", ['password' => 'NuevaTemporal123'])->assertStatus(500);
        $this->assertSame($hash, $usuario->refresh()->password);
        $this->assertFalse($usuario->debe_cambiar_password);
        $this->assertSame(0, $usuario->version_sesion);
        $this->assertSame(1, $usuario->tokens()->count());
    }
}
