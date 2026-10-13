<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Padron;
use App\Models\RangoMora;
use App\Models\Tributo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarteraTest extends TestCase
{
    use RefreshDatabase;

    private function cargarCartera(): void
    {
        $tributo = Tributo::create(['codigo' => 'PU', 'nombre' => 'Patente urbana']);
        $temprana = RangoMora::create(['nombre' => 'Temprana', 'dia_desde' => 0, 'dia_hasta' => 90, 'nivel' => 1]);
        $tardia = RangoMora::create(['nombre' => 'Tardia', 'dia_desde' => 366, 'dia_hasta' => null, 'nivel' => 3]);

        $datos = [
            ['Molino del Sur', 'C-001', '48-000001', 20, $temprana->id, 10000],
            ['Panaderia Centro', 'C-002', '48-000002', 500, $tardia->id, 250000],
            ['Taller Norte', 'C-003', '48-000003', 700, $tardia->id, 90000],
        ];

        foreach ($datos as [$nombre, $codigo, $cm, $dias, $rango, $importe]) {
            $contribuyente = Contribuyente::create(['codigo_contribuyente' => $codigo, 'nombre' => $nombre]);
            $padron = Padron::create(['cm' => $cm, 'contribuyente_id' => $contribuyente->id, 'pad_tipo' => 'URBANO']);
            Deuda::create([
                'padron_id' => $padron->id,
                'tributo_id' => $tributo->id,
                'rango_mora_id' => $rango,
                'estado' => 'vencida',
                'dias_mora' => $dias,
                'importe_vencido' => $importe,
                'importe_total' => $importe,
            ]);
        }
    }

    public function test_la_cartera_exige_sesion(): void
    {
        $this->getJson('/api/cartera')->assertUnauthorized();
    }

    public function test_la_cartera_exige_el_permiso_ver_cartera(): void
    {
        $this->actingAs($this->usuarioCon('registrar_acciones'));

        $this->getJson('/api/cartera')->assertForbidden();
        $this->getJson('/api/cartera/resumen')->assertForbidden();
    }

    public function test_lista_ordenada_por_mora_y_filtra_por_segmento(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $respuesta = $this->getJson('/api/cartera')->assertOk();
        $respuesta->assertJsonCount(3, 'data');
        // orden por defecto: mora descendente
        $this->assertSame(700, $respuesta->json('data.0.dias_mora'));

        $tardia = RangoMora::where('nombre', 'Tardia')->firstOrFail();
        $this->getJson("/api/cartera?rango_mora_id={$tardia->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // busqueda por nombre de contribuyente (ILIKE, insensible a mayusculas)
        $this->getJson('/api/cartera?q=panaderia')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cm', '48-000002');

        $this->getJson('/api/cartera?importe_min=100000')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_el_resumen_agrega_por_segmento(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/cartera/resumen')
            ->assertOk()
            ->assertJsonPath('padrones', 3)
            ->assertJsonPath('deuda_vencida', 350000)
            ->assertJsonPath('segmentos.1.nombre', 'Tardia')
            ->assertJsonPath('segmentos.1.padrones', 2);
    }
}
