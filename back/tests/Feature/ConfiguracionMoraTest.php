<?php

namespace Tests\Feature;

use App\Models\ClaseDeudor;
use App\Models\ConfiguracionAccionMora;
use App\Models\ConfiguracionMora;
use App\Models\Deuda;
use Database\Seeders\ClasificacionesMoraSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ConfiguracionMoraTest extends TestCase
{
    use RefreshDatabase;

    public function test_carga_inicial_repetible_conserva_ediciones_deudas_y_acciones(): void
    {
        $deuda = Deuda::factory()->create();
        $accion = ConfiguracionAccionMora::factory()->create();
        $originalDeuda = $deuda->fresh()->getRawOriginal();
        $originalAccion = $accion->fresh()->getRawOriginal();
        $this->seed(ClasificacionesMoraSeeder::class);
        $clase = ClaseDeudor::where('codigo', 'concesiones')->firstOrFail();
        $this->assertSame('excluye', $clase->modo_codigos);
        $this->assertSame(['10206', '7502', '7503'], $clase->codigos);
        $this->assertSame([90, 364, null], array_column($clase->configuracionMora->rangos(), 'dia_hasta'));
        $clase->update(['estado' => 'inactivo', 'nombre' => 'Concesiones municipales']);
        $clase->configuracionMora->update(['temprana_hasta' => 30]);

        $this->seed(ClasificacionesMoraSeeder::class);
        $this->assertDatabaseCount('clases_deudor', 6);
        $this->assertDatabaseCount('configuraciones_mora', 7);
        $this->assertSame('inactivo', $clase->fresh()->estado);
        $this->assertSame('Concesiones municipales', $clase->fresh()->nombre);
        $this->assertSame([0, 31, 365], array_column($clase->fresh()->configuracionMora->rangos(), 'dia_desde'));
        $this->assertSame($originalDeuda, $deuda->fresh()->getRawOriginal());
        $this->assertSame($originalAccion, $accion->fresh()->getRawOriginal());
    }

    public function test_nueva_clase_normaliza_codigos_y_permite_limites_propios(): void
    {
        $clase = ClaseDeudor::create([
            'nombre' => 'Nueva tasa', 'pad_tipo' => ' nuevo ', 'modo_codigos' => 'incluye',
            'codigos' => ['0099', ' 100 ', '99'],
        ]);
        $this->assertSame('NUEVO', $clase->pad_tipo);
        $this->assertSame(['100', '99'], $clase->codigos);
        $configuracion = $clase->configuracionMora()->create(['temprana_hasta' => 30, 'inicial_hasta' => 180]);
        $this->assertSame([0, 31, 181], array_column($configuracion->rangos(), 'dia_desde'));
        $this->assertSame([30, 180, null], array_column($configuracion->rangos(), 'dia_hasta'));
    }

    public function test_rechaza_regla_duplicada_aunque_los_codigos_tengan_otro_orden(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->expectException(ValidationException::class);
        ClaseDeudor::create([
            'nombre' => 'Duplicada', 'pad_tipo' => ' fac ', 'modo_codigos' => 'incluye',
            'codigos' => ['07503', '7502', '7503'],
        ]);
    }

    public function test_rechaza_codigos_invalidos_y_reglas_incompletas(): void
    {
        foreach ([[], ['abc'], [null], [1.5]] as $codigos) {
            try {
                ClaseDeudor::create(['nombre' => 'Inválida', 'pad_tipo' => 'FAC', 'modo_codigos' => 'incluye', 'codigos' => $codigos]);
                $this->fail('Se aceptaron códigos inválidos.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('codigos', $e->errors());
            }
        }
        $this->assertDatabaseCount('clases_deudor', 0);
    }

    public function test_rechaza_limites_negativos_invertidos_o_fraccionarios(): void
    {
        foreach ([[-1, 364], [90, 90], [90, 30], [30.5, 364]] as [$temprana, $inicial]) {
            try {
                ConfiguracionMora::create(['temprana_hasta' => $temprana, 'inicial_hasta' => $inicial]);
                $this->fail('Se aceptaron límites inválidos.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_base_impide_dos_configuraciones_generales(): void
    {
        ConfiguracionMora::create(['temprana_hasta' => 90, 'inicial_hasta' => 364]);
        $this->expectException(QueryException::class);
        DB::table('configuraciones_mora')->insert(['temprana_hasta' => 30, 'inicial_hasta' => 180]);
    }

    public function test_base_impide_limites_invalidos_sin_pasar_por_el_modelo(): void
    {
        $this->expectException(QueryException::class);
        DB::table('configuraciones_mora')->insert(['temprana_hasta' => 90, 'inicial_hasta' => 89]);
    }

    public function test_base_impide_reglas_exactamente_duplicadas(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->expectException(QueryException::class);
        DB::table('clases_deudor')->insert([
            'nombre' => 'Duplicada', 'pad_tipo' => 'FAC', 'modo_codigos' => 'incluye',
            'codigos' => json_encode(['7502', '7503']),
        ]);
    }

    public function test_base_impide_dos_perfiles_para_la_misma_clase(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $clase = ClaseDeudor::where('codigo', 'ciu')->firstOrFail();
        $this->expectException(QueryException::class);
        DB::table('configuraciones_mora')->insert([
            'clase_deudor_id' => $clase->id, 'temprana_hasta' => 30, 'inicial_hasta' => 180,
        ]);
    }

    public function test_clase_heredada_sin_regla_conserva_sus_relaciones(): void
    {
        $clase = ClaseDeudor::create(['nombre' => 'Clase heredada']);
        $deuda = Deuda::factory()->create(['clase_deudor_id' => $clase->id]);
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->assertSame($clase->id, $deuda->fresh()->clase_deudor_id);
        $this->assertNull($clase->fresh()->modo_codigos);
        $this->assertNull($clase->fresh()->configuracionMora);
    }
}
