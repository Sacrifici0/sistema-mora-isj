<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Services\Auditoria\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditoriaEsquemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_registrar_guarda_actor_operacion_y_resultado(): void
    {
        $usuario = $this->usuarioCon();
        $this->actingAs($usuario);
        $auditor = app(Auditor::class);
        $registro = $auditor->registrar(Auditor::CREAR, 'tipo_accion', 5, null, ['nombre' => 'Carta']);

        $this->assertEquals($usuario->id, $registro->user_id);
        $this->assertEquals('CREAR', $registro->tipo_operacion);
        $this->assertEquals('tipo_accion', $registro->entidad);
        $this->assertEquals(5, $registro->entidad_id);
        $this->assertEquals('EXITOSA', $registro->resultado);
        $this->assertEquals('WEB', $registro->fuente);

        $this->assertDatabaseHas('auditorias', [
            'entidad' => 'tipo_accion',
            'entidad_id' => 5,
        ]);
    }

    public function test_registrar_quita_las_claves_sensibles(): void
    {
        $auditor = app(Auditor::class);
        $registro = $auditor->registrar(Auditor::CREAR, 'usuario', null, null, [
            'nombre' => 'Ana',
            'password' => 'x',
            'api_secret' => 'y',
            'datos' => [
                'remember_token' => 'z',
                'email' => 'a@b.uy',
            ],
        ]);

        // jsonb reordena las claves al guardarlas: se compara el contenido, no el orden.
        $registro = Auditoria::query()->first();
        $this->assertEquals([
            'nombre' => 'Ana',
            'datos' => ['email' => 'a@b.uy'],
        ], $registro->valores_despues);
    }

    public function test_registrar_admite_listas_con_claves_enteras(): void
    {
        $registro = app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'tipo_accion', 1, null, [
            'segmentos' => [['rango_mora_id' => 1, 'canal_id' => null]],
        ]);

        $this->assertSame([['rango_mora_id' => 1, 'canal_id' => null]], $registro->valores_despues['segmentos']);
    }

    public function test_la_auditoria_no_se_puede_modificar(): void
    {
        $auditor = app(Auditor::class);
        $auditor->registrar(Auditor::CREAR, 'test', 1);
        $this->expectException(QueryException::class);
        DB::table('auditorias')->update(['accion' => 'otra']);
    }

    public function test_la_auditoria_no_se_puede_eliminar(): void
    {
        $auditor = app(Auditor::class);
        $auditor->registrar(Auditor::CREAR, 'test', 1);
        $this->expectException(QueryException::class);
        DB::table('auditorias')->delete();
    }

    public function test_la_auditoria_no_se_puede_truncar(): void
    {
        $this->expectException(QueryException::class);
        DB::statement('TRUNCATE auditorias');
    }

    public function test_un_mes_sin_particion_cae_en_la_particion_por_defecto(): void
    {
        DB::table('auditorias')->insert([
            'fecha_hora' => '2031-01-15 10:00:00',
            'tipo_operacion' => 'CREAR',
            'entidad' => 'x',
        ]);

        $tabla = DB::selectOne("SELECT tableoid::regclass::text AS tabla FROM auditorias WHERE fecha_hora = '2031-01-15 10:00:00'")->tabla;
        $this->assertSame('auditorias_default', $tabla);
    }

    public function test_el_mes_actual_tiene_su_particion(): void
    {
        $nombre = 'auditorias_'.CarbonImmutable::now()->format('Y_m');
        $auditor = app(Auditor::class);
        $auditor->registrar(Auditor::CREAR, 'test', 1);

        $tabla = DB::selectOne('SELECT tableoid::regclass::text AS tabla FROM auditorias LIMIT 1')->tabla;
        $this->assertSame($nombre, $tabla);
    }

    public function test_el_comando_de_particiones_es_idempotente(): void
    {
        $this->artisan('auditoria:particiones', ['--meses' => 4])->assertSuccessful();
        $this->artisan('auditoria:particiones', ['--meses' => 4])->assertSuccessful();

        $cantidad = DB::selectOne("SELECT count(*) AS n FROM pg_inherits WHERE inhparent = 'auditorias'::regclass")->n;
        $this->assertEquals(5, (int) $cantidad);
    }
}
