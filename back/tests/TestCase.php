<?php

namespace Tests;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $conexion = $app['config']->get('database.default');

        $baseConfigurada = $app['config']->get(
            "database.connections.{$conexion}.database"
        );

        if (
            !$app->environment('testing')
            || $conexion !== 'pgsql'
            || $baseConfigurada !== 'mora_test'
        ) {
            throw new RuntimeException(
                'Pruebas canceladas: entorno o base de datos incorrectos.'
            );
        }

        $baseReal = $app['db']
            ->connection()
            ->selectOne('SELECT current_database() AS base')
            ->base;

        if ($baseReal !== 'mora_test') {
            throw new RuntimeException(
                'Pruebas canceladas: la conexión real no utiliza mora_test.'
            );
        }

        return $app;
    }

    /** Usuario con un rol propio que tiene exactamente los permisos pedidos. */
    protected function usuarioCon(string ...$permisos): User
    {
        $usuario = User::create([
            'name' => 'Usuario de prueba',
            'email' => uniqid('prueba').'@test.uy',
            'password' => 'secreta123',
        ]);

        $rol = Rol::create([
            'nombre' => 'rol_'.uniqid(),
        ]);

        $rol->permisos()->sync(
            collect($permisos)
                ->map(
                    fn (string $nombre) =>
                        Permiso::firstOrCreate([
                            'nombre' => $nombre,
                        ])->id
                )
                ->all()
        );

        $usuario->roles()->sync([$rol->id]);

        return $usuario;
    }
}