<?php

namespace Tests\Feature;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\Seguridad\CatalogoPermisos;
use Database\Seeders\AuthSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_instalacion_nueva_conserva_accesos_de_demostracion(): void
    {
        $this->seed(AuthSeeder::class);

        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('permisos', count(CatalogoPermisos::todos()));
        $this->assertDatabaseCount('users', 4);
        foreach (User::all() as $usuario) {
            $this->assertTrue(Hash::check('password', $usuario->password));
            $this->assertFalse($usuario->debe_cambiar_password);
            $this->assertSame('activo', $usuario->estado);
            $this->assertCount(1, $usuario->roles);
        }
        $admin = User::where('email', 'silvana.pereyra@imsj.gub.uy')->firstOrFail();
        foreach (array_keys(CatalogoPermisos::todos()) as $permiso) {
            $this->assertTrue($admin->tienePermiso($permiso));
        }
    }

    public function test_repetir_semilla_conserva_concesiones_revocaciones_y_cuentas_modificadas(): void
    {
        $this->seed(AuthSeeder::class);
        $analista = Rol::where('nombre', 'ANALISTA')->firstOrFail();
        $aprobador = Rol::where('nombre', 'APROBADOR')->firstOrFail();
        $analista->permisos()->sync(Permiso::whereIn('nombre', ['ver_cartera', 'validar_acciones'])->pluck('id'));
        $aprobador->permisos()->detach();
        $usuario = User::where('email', 'martin.cabrera@imsj.gub.uy')->firstOrFail();
        $usuario->roles()->sync([$analista->id, $aprobador->id]);
        $usuario->forceFill([
            'name' => 'Nombre actualizado', 'estado' => 'inactivo',
            'password' => 'OtraClaveTemporal123', 'debe_cambiar_password' => true,
        ])->save();
        $hash = $usuario->password;

        $this->seed(AuthSeeder::class);
        $this->seed(AuthSeeder::class);

        $this->assertEqualsCanonicalizing(['ver_cartera', 'validar_acciones'], $analista->permisos()->pluck('nombre')->all());
        $this->assertSame(0, $aprobador->permisos()->count());
        $this->assertEqualsCanonicalizing([$analista->id, $aprobador->id], $usuario->roles()->pluck('roles.id')->all());
        $usuario->refresh();
        $this->assertSame($hash, $usuario->password);
        $this->assertSame('Nombre actualizado', $usuario->name);
        $this->assertSame('inactivo', $usuario->estado);
        $this->assertTrue($usuario->debe_cambiar_password);
        $this->assertDatabaseCount('users', 4);
    }

    public function test_capacidades_protegidas_exigen_rol_administrador_aunque_se_asignen_a_otro_rol(): void
    {
        $usuario = $this->usuarioCon(...array_keys(CatalogoPermisos::PROTEGIDOS));
        foreach (array_keys(CatalogoPermisos::PROTEGIDOS) as $permiso) {
            $this->assertFalse(Gate::forUser($usuario)->allows($permiso));
        }
        $admin = Rol::create(['nombre' => CatalogoPermisos::ADMINISTRADOR]);
        $usuario->roles()->attach($admin);
        foreach (array_keys(CatalogoPermisos::PROTEGIDOS) as $permiso) {
            $this->assertTrue(Gate::forUser($usuario)->allows($permiso));
        }
        $usuario->roles()->detach($admin);
        $this->assertFalse($usuario->tienePermiso('administrar_usuarios'));
    }

    public function test_actualizacion_de_instalacion_existente_no_reasigna_roles_ni_exige_cambio_password(): void
    {
        $admin = Rol::create(['nombre' => 'ADMINISTRADOR']);
        $permiso = Permiso::create(['nombre' => 'ver_cartera']);
        $admin->permisos()->attach($permiso);
        $usuario = User::create([
            'name' => 'Cuenta existente', 'email' => 'silvana.pereyra@imsj.gub.uy',
            'password' => 'ClaveExistente123',
        ]);
        $usuario->roles()->attach($admin);
        $this->seed(AuthSeeder::class);

        $this->assertFalse($usuario->refresh()->debe_cambiar_password);
        $this->assertTrue(Hash::check('ClaveExistente123', $usuario->password));
        $this->assertEqualsCanonicalizing(
            ['ver_cartera', 'exportar', 'ver_seguimiento', ...array_keys(CatalogoPermisos::PROTEGIDOS)],
            $admin->permisos()->pluck('nombre')->all(),
        );
    }

    public function test_instalacion_nueva_asigna_correctamente_permiso_confirmar_pagos(): void
    {
        $this->seed(AuthSeeder::class);

        $this->assertArrayHasKey(
            'confirmar_pagos',
            CatalogoPermisos::todos()
        );

        $this->assertDatabaseHas('permisos', [
            'nombre' => 'confirmar_pagos',
        ]);

        foreach (['ADMINISTRADOR', 'APROBADOR'] as $nombre) {
            $rol = Rol::where('nombre', $nombre)->firstOrFail();

            $this->assertTrue(
                $rol->permisos()
                    ->where('nombre', 'confirmar_pagos')
                    ->exists()
            );
        }

        foreach (['ANALISTA', 'NOTIFICADOR'] as $nombre) {
            $rol = Rol::where('nombre', $nombre)->firstOrFail();

            $this->assertFalse(
                $rol->permisos()
                    ->where('nombre', 'confirmar_pagos')
                    ->exists()
            );
        }
    }
}
