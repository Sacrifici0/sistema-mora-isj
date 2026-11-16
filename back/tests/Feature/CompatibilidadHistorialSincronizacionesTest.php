<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompatibilidadHistorialSincronizacionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_reutiliza_los_campos_de_padrones_anteriores_y_copia_el_bloque(): void
    {
        $pagos = require database_path('migrations/2026_11_16_140000_resolver_pendientes_con_cobros.php');
        $pagos->down();
        $ausencias = require database_path('migrations/2026_11_16_130000_detectar_ausencias_de_pendientes.php');
        $ausencias->down();
        $migracion = require database_path('migrations/2026_10_27_120000_preparar_importacion_parcial_institucional.php');
        $migracion->down();
        Schema::table('padrones', function (Blueprint $table) {
            foreach (['numero_padron', 'matricula', 'block', 'unidad', 'localidad'] as $campo) {
                $table->text($campo)->nullable();
            }
        });
        $contribuyente = DB::table('contribuyentes')->insertGetId([
            'codigo_contribuyente' => '123', 'nombre' => 'Ana',
        ]);
        $id = DB::table('padrones')->insertGetId([
            'cm' => '123', 'contribuyente_id' => $contribuyente,
            'numero_padron' => '456', 'block' => 'A', 'unidad' => '2',
        ]);

        $migracion->up();

        $this->assertDatabaseHas('padrones', [
            'id' => $id, 'numero_padron' => '456', 'bloque' => 'A', 'block' => 'A', 'unidad' => '2',
        ]);
        $migracion->down();
        $this->assertDatabaseHas('padrones', ['id' => $id, 'numero_padron' => '456', 'block' => 'A']);
    }

    public function test_actualiza_el_historial_anterior_sin_perder_datos_y_permite_revertir(): void
    {
        $migracion = require database_path('migrations/2026_10_27_100000_historial_y_registros_de_origen.php');
        $migracion->down();
        Schema::table('sincronizaciones', function (Blueprint $table) {
            $table->string('tipo')->default('diagnostico');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('creados')->default(0);
            $table->integer('actualizados')->default(0);
            $table->integer('sin_cambios')->default(0);
        });
        DB::statement("CREATE UNIQUE INDEX sincronizacion_contribuyentes_activa ON sincronizaciones (fuente_id) WHERE tipo = 'contribuyentes' AND estado IN ('pendiente', 'en_curso')");
        $usuario = $this->usuarioCon();
        $id = DB::table('sincronizaciones')->insertGetId([
            'tipo' => 'contribuyentes', 'estado' => 'pendiente',
            'fecha_inicio' => now(), 'user_id' => $usuario->id,
            'creados' => 3, 'actualizados' => 2, 'sin_cambios' => 1,
        ]);
        $diagnostico = DB::table('sincronizaciones')->insertGetId([
            'estado' => 'ok', 'fecha_inicio' => now(),
        ]);

        $migracion->up();

        $this->assertDatabaseHas('sincronizaciones', [
            'id' => $id, 'tipo' => 'completa', 'estado' => 'interrumpida',
            'user_id' => $usuario->id, 'cantidad_creados' => 3,
            'cantidad_actualizados' => 2, 'cantidad_sin_cambios' => 1,
            'tipo_importacion_anterior' => 'contribuyentes',
            'estado_importacion_anterior' => 'pendiente',
        ]);
        $this->assertDatabaseHas('sincronizaciones', ['id' => $diagnostico, 'tipo' => 'prueba', 'estado' => 'ok']);
        $this->assertTrue(Schema::hasTable('registros_origen'));
        $this->assertTrue(Schema::hasTable('errores_sincronizacion'));

        $migracion->down();
        $this->assertDatabaseHas('sincronizaciones', [
            'id' => $id, 'tipo' => 'contribuyentes', 'estado' => 'pendiente',
            'user_id' => $usuario->id, 'creados' => 3,
        ]);
        $migracion->up();
        $this->assertDatabaseHas('sincronizaciones', ['id' => $id, 'cantidad_creados' => 3]);
    }
}
