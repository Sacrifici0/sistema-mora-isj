<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ImportadorCobros;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Padron;
use App\Services\Sincronizacion\EjecucionesCobros;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportadorCobrosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
    }

    private function fila(array $cambios = []): array
    {
        return array_replace(['CM' => '123', 'NUMERO_COBRO' => '9223372036854775807',
            'FECHA_COBRO' => '2026-10-25', 'IMPORTE_TOTAL' => '100.25', 'PERSONA' => null], $cambios);
    }

    private function pagina(array $filas, int $pagina = 1, int $total = 1, int $cantidad = 100): array
    {
        return ['data' => $filas, 'meta' => ['current_page' => $pagina, 'per_page' => $cantidad,
            'total' => $total, 'last_page' => (int) ceil($total / $cantidad), 'has_more' => $pagina * $cantidad < $total]];
    }

    private function importar(string $origen = 'Geo Tributo', int $cantidad = 100): array
    {
        return app(ImportadorCobros::class)->importar('2026-10-25', '2026-10-26', $origen, $cantidad);
    }

    public function test_todas_las_paginas_reimportacion_cambios_y_vinculacion_sin_tocar_deuda(): void
    {
        $fuente = Fuente::factory()->create(['nombre' => 'Geo Tributo']);
        $padron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '123']);
        $deuda = Deuda::factory()->vencida()->create(['padron_id' => $padron->id]);
        $original = $deuda->fresh()->getRawOriginal();
        $fila1 = $this->fila();
        $fila2 = $this->fila(['CM' => '456', 'IMPORTE_TOTAL' => null]);
        Http::fakeSequence()->push($this->pagina([$fila1], 1, 2, 1))->push($this->pagina([$fila2], 2, 2, 1))
            ->push($this->pagina([$fila1], 1, 2, 1))->push($this->pagina([$fila2], 2, 2, 1))
            ->push($this->pagina([$this->fila(['IMPORTE_TOTAL' => '-0.01', 'FECHA_COBRO' => '2026-10-25 14:30:00'])]));
        $primera = $this->importar(cantidad: 1)[0];
        $this->assertSame(2, $primera['resumen']['creadas']);
        $this->assertSame(2, $primera['resumen']['paginas']);
        $this->assertSame('con_incidencias', $primera['estado']);
        $nuevo = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '456']);
        $segunda = $this->importar(cantidad: 1)[0];
        $this->assertSame('ok', $segunda['estado']);
        $this->assertSame(1, $segunda['resumen']['sin_cambios']);
        $this->assertSame(1, $segunda['resumen']['actualizadas']);
        $this->assertDatabaseHas('cobros_informados', ['cm' => '456', 'padron_id' => $nuevo->id, 'importe_informado' => null]);
        $tercera = $this->importar()[0];
        $this->assertSame(1, $tercera['resumen']['actualizadas']);
        $this->assertDatabaseHas('cobros_informados', ['cm' => '123', 'importe_informado' => '-0.01', 'hora_cobro' => '14:30:00']);
        $this->assertDatabaseCount('cobros_informados', 2);
        $this->assertDatabaseCount('observaciones_cobros', 5);
        $this->assertSame($original, $deuda->fresh()->getRawOriginal());
        Http::assertSent(fn ($r) => $r['page'] == 2 && $r['fecha_desde'] === '2026-10-25' && $r['fecha_hasta'] === '2026-10-26');
    }

    public function test_precision_json_y_datos_originales_sin_float(): void
    {
        $pagina = json_encode($this->pagina([$this->fila(['IMPORTE_TOTAL' => '9007199254740993.12', 'BLOCK' => '', 'NUEVO' => 'original'])]));
        $pagina = str_replace(['"9007199254740993.12"', '"9223372036854775807"'], ['9007199254740993.12', '9223372036854775807'], $pagina);
        Http::fake(['*' => Http::response($pagina)]);
        $this->importar();
        $this->assertDatabaseHas('cobros_informados', ['importe_informado' => '9007199254740993.12', 'numero_cobro' => '9223372036854775807']);
        $datos = json_decode(DB::table('observaciones_cobros')->value('datos'), true);
        $this->assertSame('9007199254740993.12', $datos['IMPORTE_TOTAL']);
        $this->assertSame('', $datos['BLOCK']);
        $this->assertSame('original', $datos['NUEVO']);
        $this->assertNull($datos['PERSONA']);
        $this->assertDatabaseCount('padrones', 0);
        $this->assertDatabaseCount('deudas', 0);
    }

    public function test_fallo_de_pagina_conserva_observaciones_sin_proyectar_y_otro_origen_continua(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()], 1, 2, 1))->push('secreto privado', 500)
            ->push($this->pagina([], 1, 0, 1));
        $resultados = $this->importar('ambos', 1);
        $this->assertSame('error', $resultados[0]['estado']);
        $this->assertSame('ok', $resultados[1]['estado']);
        $this->assertSame(1, $resultados[0]['resumen']['recibidas']);
        $this->assertStringNotContainsString('secreto', $resultados[0]['error']);
        $this->assertDatabaseCount('cobros_informados', 0);
        $this->assertDatabaseHas('observaciones_cobros', ['resultado' => 'recibida']);
    }

    public function test_duplicados_entre_paginas_y_fechas_fuera_de_periodo_quedan_rechazados(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()], 1, 2, 1))
            ->push($this->pagina([$this->fila(['IMPORTE_TOTAL' => '200.00'])], 2, 2, 1))
            ->push($this->pagina([$this->fila(['FECHA_COBRO' => '2026-10-26'])]));
        $r = $this->importar(cantidad: 1)[0];
        $this->assertSame(2, $r['resumen']['rechazadas']);
        $this->assertSame('con_incidencias', $r['estado']);
        $this->assertSame(1, $this->importar()[0]['resumen']['rechazadas']);
        $this->assertDatabaseCount('cobros_informados', 0);
        $this->assertDatabaseCount('observaciones_cobros', 3);
    }

    public function test_ventanas_diarias_y_dia_actual_provisional(): void
    {
        Http::fake(['*' => Http::response($this->pagina([], total: 0))]);
        $resultados = app(ImportadorCobros::class)->importar('2026-10-25', '2026-10-28');
        $this->assertCount(6, $resultados);
        $this->assertFalse($resultados[0]['provisional']);
        $this->assertTrue($resultados[4]['provisional']);
        $this->assertSame('2026-10-28', $resultados[5]['hasta']);
        Http::assertSentCount(6);
    }

    public function test_comando_rechaza_fechas_y_opciones_invalidas_antes_de_consultar(): void
    {
        foreach ([['desde' => '2026-02-30', 'hasta' => '2026-03-02'],
            ['desde' => '2026-10-25', 'hasta' => '2026-10-25'],
            ['desde' => '2026-10-25', 'hasta' => '2026-10-29'],
            ['desde' => '2026-10-25', 'hasta' => '2026-10-26', '--por-pagina' => '1.5']] as $opciones) {
            $this->artisan('institucional:importar-cobros', $opciones)->assertFailed();
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('importaciones_cobros', 0);
    }

    public function test_paginacion_inconsistente_y_redirecciones_no_se_proyectan(): void
    {
        $invalida = $this->pagina([$this->fila()]);
        $invalida['meta']['has_more'] = true;
        Http::fakeSequence()->push($invalida)->push('', 302, ['Location' => 'https://otro.test']);
        $this->assertSame('error', $this->importar()[0]['estado']);
        $this->assertSame('error', $this->importar()[0]['estado']);
        $this->assertDatabaseCount('cobros_informados', 0);
        Http::assertSentCount(2);
    }

    public function test_reintento_despues_de_fallo_y_respuesta_vacia_conservan_cobros(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()], 1, 2, 1))->push('privado', 500)
            ->push($this->pagina([$this->fila()], 1, 2, 1))
            ->push($this->pagina([$this->fila(['CM' => '456'])], 2, 2, 1))
            ->push($this->pagina([], total: 0));
        $this->assertSame('error', $this->importar(cantidad: 1)[0]['estado']);
        $this->assertSame(2, $this->importar(cantidad: 1)[0]['resumen']['creadas']);
        $this->assertSame('ok', $this->importar()[0]['estado']);
        $this->assertDatabaseCount('cobros_informados', 2);
        $this->assertDatabaseCount('observaciones_cobros', 3);
        $this->assertDatabaseCount('importaciones_cobros', 3);
    }

    public function test_no_sobrescribe_consultas_posteriores_y_registra_numero_en_otra_fecha(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()]))
            ->push($this->pagina([$this->fila(['IMPORTE_TOTAL' => '200.00'])]))
            ->push($this->pagina([$this->fila(['FECHA_COBRO' => '2026-10-26'])]));
        $this->importar();
        DB::table('cobros_informados')->update(['ultima_consulta_en' => now()->addMinute()]);
        $this->assertSame(1, $this->importar()[0]['resumen']['rechazadas']);
        $this->assertSame('100.25', DB::table('cobros_informados')->value('importe_informado'));
        $r = app(ImportadorCobros::class)->importar('2026-10-26', '2026-10-27', 'Geo Tributo')[0];
        $this->assertSame(1, $r['resumen']['creadas']);
        $this->assertSame('con_incidencias', $r['estado']);
        $this->assertDatabaseCount('cobros_informados', 2);
        $ultima = json_decode(DB::table('observaciones_cobros')->orderByDesc('id')->value('incidencias'), true);
        $this->assertContains('El número de cobro también fue informado en otra fecha; requiere revisión.', $ultima);
    }

    public function test_la_proyeccion_renueva_la_vigencia_cada_latido(): void
    {
        $cantidad = 2 * ImportadorCobros::LATIDO;
        $filas = array_map(fn ($i) => $this->fila(['CM' => (string) (1000 + $i)]), range(1, $cantidad));
        Http::fakeSequence()->push($this->pagina($filas, 1, $cantidad, $cantidad));
        $llamadas = 0;
        $r = app(ImportadorCobros::class)->importar('2026-10-25', '2026-10-26', 'Geo Tributo', $cantidad,
            vigente: function () use (&$llamadas) {
                $llamadas++;
            })[0];
        // Inicio + 1 página + inicio de la proyección + 2 latidos.
        $this->assertSame(5, $llamadas);
        $this->assertSame($cantidad, $r['resumen']['creadas']);
    }

    public function test_cambio_de_total_entre_paginas_se_avisa_y_no_cuenta_como_completo(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()], 1, 2, 1))
            ->push($this->pagina([$this->fila(['CM' => '456'])], 2, 3, 1))
            ->push($this->pagina([$this->fila(['CM' => '789'])], 3, 3, 1));
        $r = $this->importar(cantidad: 1)[0];
        $this->assertSame('con_incidencias', $r['estado']);
        $this->assertSame(3, $r['resumen']['creadas']);
        $this->assertStringContainsString('cambió de 2 a 3 en la página 2', $r['resumen']['avisos'][0]);
        $this->assertFalse(EjecucionesCobros::completo([...$r, 'provisional' => false]));
    }
}
