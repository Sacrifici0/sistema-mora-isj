<?php

namespace Tests\Feature;

use App\Models\Canal;
use App\Models\ConfiguracionAccionMora;
use App\Models\Deuda;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use Database\Seeders\ClasificacionesMoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MoraActualTest extends TestCase
{
    use RefreshDatabase;

    public function test_cambia_de_segmento_al_consultar_sin_escribir_y_todas_las_vistas_coinciden(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        $temprana = RangoMora::factory()->temprana()->create();
        $inicial = RangoMora::factory()->inicial()->create();
        $deuda = Deuda::factory()->create([
            'fecha_primera_vencida' => '2026-07-29', 'importe_vencido' => '10.25',
            'dias_mora' => 7, 'rango_mora_id' => null,
        ]);
        $original = $deuda->fresh()->getRawOriginal();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/cartera')->assertOk()->assertJsonPath('data.0.dias_mora', 90)
            ->assertJsonPath('data.0.segmento.id', $temprana->id);

        // Todavía es el 27 en Uruguay, aunque UTC ya cambió de día.
        $this->travelTo(Carbon::parse('2026-10-28 02:59:00', 'UTC'));
        $this->getJson('/api/cartera')->assertOk()->assertJsonPath('data.0.dias_mora', 90);
        $this->travelTo(Carbon::parse('2026-10-28 03:00:00', 'UTC'));

        $this->getJson('/api/cartera')->assertOk()->assertJsonPath('data.0.dias_mora', 91)
            ->assertJsonPath('data.0.segmento.id', $inicial->id);
        $this->getJson("/api/cartera?rango_mora_id={$temprana->id}")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/cartera?rango_mora_id={$inicial->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/cartera/resumen?rango_mora_id={$inicial->id}")->assertOk()
            ->assertJsonPath('sin_clasificar', 0)->assertJsonPath('deuda_vencida', '10.25')
            ->assertJsonPath('segmentos.0.rango_mora_id', $inicial->id)->assertJsonPath('segmentos.0.padrones', 1);
        $this->getJson("/api/cartera/{$deuda->id}")->assertOk()->assertJsonPath('dias_mora', 91)
            ->assertJsonPath('rango_mora_id', $inicial->id)->assertJsonPath('rango_mora.nombre', 'Inicial');
        $this->getJson("/api/padrones/{$deuda->padron_id}")->assertOk()
            ->assertJsonPath('data.deudas.0.dias_mora', 91)->assertJsonPath('data.deudas.0.rango_mora', 'Inicial');
        $this->getJson("/api/deudas/{$deuda->id}/acciones-disponibles")->assertOk()
            ->assertJsonPath('segmento.id', $inicial->id);
        $this->assertSame($original, $deuda->fresh()->getRawOriginal());
    }

    public function test_fechas_ausentes_futuras_y_perfil_ausente_no_usan_el_segmento_guardado(): void
    {
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        $rango = RangoMora::factory()->create(['activo' => false]);
        RangoMora::factory()->create(['fecha_desde' => '2026-10-28']);
        RangoMora::factory()->create(['fecha_hasta' => '2026-10-26']);
        foreach ([null, '2026-10-28', '2026-10-20'] as $fecha) {
            Deuda::factory()->create(['fecha_primera_vencida' => $fecha, 'rango_mora_id' => $rango->id, 'dias_mora' => 999]);
        }
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/cartera?sin_clasificar=1')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.dias_mora', 7)->assertJsonPath('data.0.segmento', null)
            ->assertJsonPath('data.1.dias_mora', null)->assertJsonPath('data.2.dias_mora', null);
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('sin_clasificar', 3)
            ->assertJsonCount(0, 'segmentos');
    }

    public function test_limites_generales_no_usan_rangos_heredados_por_tributo(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        RangoMora::factory()->temprana()->create();
        $inicial = RangoMora::factory()->inicial()->create();
        $tardia = RangoMora::factory()->tardia()->create();
        $deuda = Deuda::factory()->vencida(364, 10)->create();
        RangoMora::factory()->inicial()->create(['tributo_id' => $deuda->tributo_id]);
        Deuda::factory()->vencida(365, 20)->create(['tributo_id' => null]);
        Deuda::factory()->vencida(364, 30)->create(['tributo_id' => null]);
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/cartera')->assertOk()->assertJsonPath('data.0.segmento.id', $tardia->id)
            ->assertJsonPath('data.1.segmento.id', $inicial->id)->assertJsonPath('data.2.segmento.id', $inicial->id);
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('padrones', 3)
            ->assertJsonPath('deuda_vencida', '60.00')->assertJsonCount(2, 'segmentos');
    }

    public function test_la_cartera_sugiere_las_acciones_habilitadas_para_el_segmento(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        $temprana = RangoMora::factory()->temprana()->create();
        $inicial = RangoMora::factory()->inicial()->create();
        $canal = Canal::factory()->create(['nombre' => 'SMS']);
        $configurar = fn (string $nombre, RangoMora $rango, array $extra = []) => ConfiguracionAccionMora::factory()->create([
            'tipo_accion_id' => TipoAccion::factory()->create(['nombre' => $nombre])->id, 'rango_mora_id' => $rango->id, ...$extra]);
        $configurar('Recordatorio', $temprana, ['canal_id' => $canal->id]);
        $configurar('Aviso', $temprana);
        $configurar('Deshabilitada', $temprana, ['habilitado' => false]);
        $configurar('Intimación', $inicial);
        Deuda::factory()->create(['fecha_primera_vencida' => '2026-10-17']);
        Deuda::factory()->create(['fecha_primera_vencida' => null]);
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/cartera?orden=mora&direccion=desc')->assertOk()
            ->assertJsonPath('data.0.acciones_sugeridas', [
                ['nombre' => 'Aviso', 'canal' => null], ['nombre' => 'Recordatorio', 'canal' => 'SMS'],
            ])
            ->assertJsonPath('data.1.acciones_sugeridas', []);
    }
}
