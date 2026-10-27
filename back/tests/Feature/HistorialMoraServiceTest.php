<?php

namespace Tests\Feature;

use App\Models\Deuda;
use App\Models\HistorialMora;
use App\Models\RangoMora;
use App\Models\Tributo;
use App\Services\Mora\HistorialMoraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class HistorialMoraServiceTest extends TestCase
{
    use RefreshDatabase;

    private HistorialMoraService $servicio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servicio = app(HistorialMoraService::class);

        RangoMora::factory()->temprana()->create();
        RangoMora::factory()->inicial()->create();
        RangoMora::factory()->tardia()->create();
    }

    public function test_asigna_rango_temprana_y_crea_historial(): void
    {
        $deuda = Deuda::factory()->create();

        $this->servicio->actualizar($deuda, 50);

        $deuda->refresh();

        $this->assertSame(50, $deuda->dias_mora);
        $this->assertSame('Temprana', $deuda->rangoMora->nombre);

        $this->assertDatabaseHas('historial_mora', [
            'deuda_id' => $deuda->id,
            'rango_mora_id' => $deuda->rango_mora_id,
            'dias_mora' => 50,
            'fecha_hasta' => null,
        ]);
    }

    public function test_cierra_rango_anterior_y_abre_el_nuevo(): void
    {
        $deuda = Deuda::factory()->create();

        $this->servicio->actualizar($deuda, 90);
        $this->servicio->actualizar($deuda, 91);

        $deuda->refresh();

        $this->assertSame('Inicial', $deuda->rangoMora->nombre);

        $historial = HistorialMora::where('deuda_id', $deuda->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $historial);
        $this->assertNotNull($historial[0]->fecha_hasta);
        $this->assertNull($historial[1]->fecha_hasta);

        $this->assertSame(
            'Temprana',
            $historial[0]->rangoMora->nombre
        );

        $this->assertSame(
            'Inicial',
            $historial[1]->rangoMora->nombre
        );
    }

    public function test_no_duplica_historial_si_el_rango_no_cambia(): void
    {
        $deuda = Deuda::factory()->create();

        $this->servicio->actualizar($deuda, 91);
        $this->servicio->actualizar($deuda, 100);

        $this->assertSame(
            1,
            HistorialMora::where('deuda_id', $deuda->id)->count()
        );

        $this->assertSame(
            100,
            $deuda->fresh()->dias_mora
        );
    }

    public function test_asigna_rango_tardia(): void
    {
        $deuda = Deuda::factory()->create();

        $this->servicio->actualizar($deuda, 366);

        $this->assertSame(
            'Tardía',
            $deuda->fresh()->rangoMora->nombre
        );
    }

    public function test_rechaza_dias_negativos(): void
    {
        $deuda = Deuda::factory()->create();

        try {
            $this->servicio->actualizar($deuda, -1);

            $this->fail('Se esperaba una excepción.');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Los días de mora no pueden ser negativos.',
                $e->getMessage()
            );
        }

        $this->assertSame(
            0,
            $deuda->fresh()->dias_mora
        );

        $this->assertDatabaseCount('historial_mora', 0);
    }

    public function test_prioriza_rango_especifico_del_tributo(): void
    {
        $tributo = Tributo::factory()->create();

        $especifico = RangoMora::factory()->temprana()->create([
            'tributo_id' => $tributo->id,
            'nombre' => 'Temprana especial',
        ]);

        $deuda = Deuda::factory()->create([
            'tributo_id' => $tributo->id,
        ]);

        $this->servicio->actualizar($deuda, 50);

        $this->assertSame(
            $especifico->id,
            $deuda->fresh()->rango_mora_id
        );
    }

    public function test_inicializa_historial_si_la_deuda_ya_tiene_rango(): void
    {
        $temprana = RangoMora::where('nombre', 'Temprana')
            ->firstOrFail();

        $deuda = Deuda::factory()->create([
            'rango_mora_id' => $temprana->id,
            'dias_mora' => 40,
        ]);

        $this->servicio->actualizar($deuda, 50);

        $this->assertDatabaseCount('historial_mora', 1);

        $this->assertDatabaseHas('historial_mora', [
            'deuda_id' => $deuda->id,
            'rango_mora_id' => $temprana->id,
            'dias_mora' => 50,
            'fecha_hasta' => null,
        ]);
    }
}
