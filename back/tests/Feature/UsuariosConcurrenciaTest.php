<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use App\Services\Seguridad\UsuariosService;
use Database\Seeders\AuthSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UsuariosConcurrenciaTest extends TestCase
{
    // Se necesitan filas confirmadas para comprobar el bloqueo desde otra conexión real.
    use DatabaseMigrations;

    public function test_cambios_administrativos_se_serializan_en_postgresql(): void
    {
        $this->seed(AuthSeeder::class);
        $admin = User::where('email', 'silvana.pereyra@imsj.gub.uy')->firstOrFail();
        $objetivo = User::where('email', 'martin.cabrera@imsj.gub.uy')->firstOrFail();
        $rol = Rol::where('nombre', 'ADMINISTRADOR')->firstOrFail();
        $this->actingAs($admin);
        config(['database.connections.concurrente' => config('database.connections.'.config('database.default'))]);
        $otra = DB::connection('concurrente');
        $otra->statement("SET lock_timeout = '100ms'");
        $comprobado = false;
        DB::listen(function (QueryExecuted $consulta) use ($otra, $rol, &$comprobado) {
            if ($comprobado || $consulta->connectionName === 'concurrente'
                || ! str_contains($consulta->sql, '"roles"') || ! str_contains($consulta->sql, 'for update')) {
                return;
            }
            $comprobado = true;
            try {
                $otra->select('SELECT id FROM roles WHERE id = ? FOR UPDATE', [$rol->id]);
                $this->fail('La segunda conexión no debe adquirir el bloqueo mientras se modifica un usuario.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->errorInfo[0]);
            }
        });
        try {
            app(UsuariosService::class)->estado($admin, $objetivo->id, 'inactivo');
            $this->assertTrue($comprobado);
            // Después del commit, la siguiente operación puede tomar el bloqueo.
            $this->assertCount(1, $otra->select('SELECT id FROM roles WHERE id = ? FOR UPDATE', [$rol->id]));
            $this->assertSame('inactivo', $objetivo->refresh()->estado);
        } finally {
            DB::purge('concurrente');
        }
    }
}
