<?php

namespace Tests\Feature;

use App\Models\Deuda;
use App\Models\Padron;
use App\Services\Cartera\ClasificacionDeudor;
use Database\Seeders\ClasificacionesMoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClasificacionDeudorTest extends TestCase
{
    use RefreshDatabase;

    public function test_reglas_y_filtros_coinciden_sin_duplicar_deudas_ni_importes(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $casos = [
            ['FAC', '8000', ['concesiones']],
            ['FAC', '8000,10206,7502,7503,8000', ['concesiones', 'piscina_fraternidad', 'hogar_estudiantil']],
            ['FAC', '10206', ['piscina_fraternidad']],
            ['FAC', '7502,7503', ['hogar_estudiantil']],
            ['CIU', '201,301,2401,3101,3801', ['ciu']],
            ['CIR', '101,3802', ['cir']],
            ['SEM', '35701,801,802', ['ley_12700']],
            [' fac ', '008000; 010206 07502', ['concesiones', 'piscina_fraternidad', 'hogar_estudiantil']],
            ['FAC', null, []], ['FAC', '', []], ['FAC', 'texto,8000x', []],
            ['CIU', '1201', []], ['CIR', '201', []], ['SEM', '1801', []],
            ['CNV', '8000', []], ['OTRO', '8000', []],
        ];
        $esperadas = [];
        foreach ($casos as [$tipo, $tributos, $clases]) {
            $deuda = Deuda::factory()->create([
                'padron_id' => Padron::factory()->create(['pad_tipo' => $tipo])->id,
                'tributos_informados' => $tributos, 'importe_vencido' => '10.01',
            ]);
            $esperadas[$deuda->id] = $clases;
            $this->assertSame($clases, array_column(ClasificacionDeudor::clasificar($tipo, $tributos), 'codigo'));
        }
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $filas = $this->getJson('/api/cartera?per_page=100')->assertOk()->json('data');
        foreach ($filas as $fila) {
            $this->assertSame($esperadas[$fila['id']], array_column($fila['clasificaciones_deudor'], 'codigo'));
        }
        foreach (ClasificacionDeudor::catalogo() as $clase) {
            $ids = array_keys(array_filter($esperadas, fn ($clases) => in_array($clase['codigo'], $clases, true)));
            $ruta = '/api/cartera?clasificacion_deudor='.$clase['codigo'];
            $resultado = $this->getJson($ruta)->assertOk()->assertJsonCount(count($ids), 'data')->json('data');
            $this->assertEqualsCanonicalizing($ids, array_column($resultado, 'id'));
            $this->getJson('/api/cartera/resumen?clasificacion_deudor='.$clase['codigo'])->assertOk()
                ->assertJsonPath('padrones', count($ids))
                ->assertJsonPath('deuda_vencida', number_format(count($ids) * 10.01, 2, '.', ''));
        }
        $multiple = $filas[array_search(array_keys($esperadas)[1], array_column($filas, 'id'))];
        $this->getJson('/api/cartera/'.$multiple['id'])->assertOk()->assertJsonCount(3, 'clasificaciones_deudor');
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('padrones', count($casos))
            ->assertJsonPath('deuda_vencida', '160.16');
        $this->getJson('/api/cartera?clasificacion_deudor=inexistente')->assertUnprocessable();
    }
}
