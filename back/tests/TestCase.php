<?php

namespace Tests;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Usuario con un rol propio que tiene exactamente los permisos pedidos. */
    protected function usuarioCon(string ...$permisos): User
    {
        $usuario = User::create([
            'name' => 'Usuario de prueba',
            'email' => uniqid('prueba').'@test.uy',
            'password' => 'secreta123',
        ]);

        $rol = Rol::create(['nombre' => 'rol_'.uniqid()]);
        $rol->permisos()->sync(
            collect($permisos)
                ->map(fn (string $nombre) => Permiso::firstOrCreate(['nombre' => $nombre])->id)
                ->all()
        );
        $usuario->roles()->sync([$rol->id]);

        return $usuario;
    }
}
