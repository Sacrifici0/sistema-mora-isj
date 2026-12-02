<?php

namespace Tests\Feature;

use App\Models\ClaseDeudor;
use App\Models\ConfiguracionAccionMora;
use App\Models\ConfiguracionMora;
use App\Models\Deuda;
use App\Models\Padron;
use App\Models\RangoMora;
use Database\Seeders\ClasificacionesMoraSeeder;
use Database\Seeders\RangosMoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class MoraConfigurableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-03 12:00:00', 'America/Montevideo'));
        $this->seed([ClasificacionesMoraSeeder::class, RangosMoraSeeder::class]);
        $this->actingAs($this->usuarioCon('ver_cartera', 'administrar_clasificaciones_mora'));
    }

    private function deuda(int $dias = 45, ?string $tipo = 'FAC', ?string $codigos = '8000,7502'): Deuda
    {
        return Deuda::factory()->vencida($dias, '100.25')->create([
            'padron_id' => Padron::factory()->create(['pad_tipo' => $tipo])->id,
            'tributos_informados' => $codigos,
        ]);
    }

    public function test_deuda_multiclase_tiene_segmentos_distintos_sin_duplicar_saldo(): void
    {
        ClaseDeudor::where('codigo', 'concesiones')->firstOrFail()->configuracionMora->update(['temprana_hasta' => 30]);
        $deuda = $this->deuda();
        $original = $deuda->fresh()->getRawOriginal();
        $fila = $this->getJson('/api/cartera')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.importe_vencido', '100.25')
            ->assertJsonPath('data.0.segmento', null)
            ->assertJsonPath('data.0.clasificaciones_deudor.0.segmento.nombre', 'Inicial')
            ->assertJsonPath('data.0.clasificaciones_deudor.1.segmento.nombre', 'Temprana')
            ->assertJsonPath('data.0.clasificaciones_deudor.0.codigos_coincidentes', ['8000'])->json('data.0');
        $this->getJson('/api/cartera/resumen')->assertOk()
            ->assertJsonPath('padrones', 1)->assertJsonPath('deuda_vencida', '100.25')
            ->assertJsonPath('sin_clasificar', 0)->assertJsonPath('segmentos_no_sumables', true)
            ->assertJsonPath('segmentos.0.deuda_vencida', '100.25')->assertJsonPath('segmentos.1.deuda_vencida', '100.25');
        $this->getJson('/api/cartera?clasificacion_deudor=concesiones&segmento_nivel=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/cartera?clasificacion_deudor=concesiones&segmento_nivel=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/cartera?segmento_nivel=1')->assertOk()->assertJsonCount(1, 'data');
        $detalle = $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->json();
        $padron = $this->getJson('/api/padrones/'.$deuda->padron_id)->assertOk()->json('data.deudas.0');
        $this->assertSame($fila['clasificaciones_deudor'], $detalle['clasificaciones_deudor']);
        $this->assertSame($fila['clasificaciones_deudor'], $padron['clasificaciones_deudor']);
        $this->assertSame($original, $deuda->fresh()->getRawOriginal());
        $this->assertDatabaseCount('historial_mora', 0);
    }

    public function test_regla_nueva_y_ediciones_api_se_reflejan_sin_reimportar(): void
    {
        $deuda = $this->deuda(45, 'NUEVO', '009001');
        $this->getJson('/api/cartera')->assertOk()->assertJsonCount(0, 'data.0.clasificaciones_deudor');
        $datos = ['nombre' => 'Nueva tasa', 'pad_tipo' => 'nuevo', 'modo_codigos' => 'incluye',
            'codigos' => ['9001'], 'estado' => 'activo', 'configuracion' => ['temprana_hasta' => 30, 'inicial_hasta' => 100]];
        $id = $this->postJson('/api/configuracion/clasificaciones-mora', $datos)->assertCreated()->json('data.id');
        $this->getJson('/api/cartera?clasificacion_deudor=id:'.$id)->assertOk()
            ->assertJsonPath('data.0.clasificaciones_deudor.0.segmento.nombre', 'Inicial');
        $this->putJson('/api/configuracion/clasificaciones-mora/'.$id, [...$datos, 'version' => 1, 'configuracion' => null])->assertOk();
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()
            ->assertJsonPath('clasificaciones_deudor.0.segmento.nombre', 'Temprana')
            ->assertJsonPath('clasificaciones_deudor.0.origen_configuracion', 'general');
        $this->putJson('/api/configuracion/mora-general', ['version' => 1, 'temprana_hasta' => 10, 'inicial_hasta' => 100])->assertOk();
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('clasificaciones_deudor.0.segmento.nombre', 'Inicial');
        $this->patchJson('/api/configuracion/clasificaciones-mora/'.$id.'/estado', ['version' => 2, 'estado' => 'inactivo'])->assertOk();
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonCount(0, 'clasificaciones_deudor');
    }

    public function test_limites_fechas_y_respaldo_sin_clase(): void
    {
        foreach ([0 => 1, 90 => 1, 91 => 2, 364 => 2, 365 => 3, 366 => 3] as $dias => $nivel) {
            $deuda = $this->deuda($dias, 'CIU', '201');
            $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('clasificaciones_deudor.0.segmento.nivel', $nivel);
        }
        $deuda = $this->deuda(45, null, null);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()
            ->assertJsonPath('clasificacion_explicacion.datos_faltantes', ['PADTIPO', 'TRIBUTOS_DEUDA'])
            ->assertJsonPath('mora_explicacion.usa_general_sin_clase', true)->assertJsonPath('segmentos_mora.0.nivel', 1);
        $deuda->update(['fecha_primera_vencida' => null]);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('dias_mora', null)
            ->assertJsonPath('mora_explicacion.motivo', 'Falta el primer vencimiento informado.');
        $deuda->update(['fecha_primera_vencida' => '2026-11-04']);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('dias_mora', null)
            ->assertJsonPath('mora_explicacion.motivo', 'El primer vencimiento informado es futuro.');
    }

    public function test_ausencia_de_configuracion_no_usa_rangos_heredados(): void
    {
        $deuda = $this->deuda(45, 'CIU', '201');
        ConfiguracionMora::query()->delete();
        $this->getJson('/api/cartera?sin_clasificar=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.clasificaciones_deudor.0.segmento', null)
            ->assertJsonPath('data.0.clasificaciones_deudor.0.motivo_sin_segmento', 'Falta una configuración de rangos aplicable.');
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('sin_clasificar', 1);
    }

    public function test_numero_de_consultas_no_crece_por_fila(): void
    {
        $this->deuda();
        DB::enableQueryLog();
        $this->getJson('/api/cartera')->assertOk();
        $una = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 15; $i++) {
            $this->deuda();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/cartera')->assertOk()->assertJsonCount(16, 'data');
        $varias = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual($una, $varias);
    }

    #[Group('GES-01')]
    #[Group('GES-02')]
    public function test_acciones_consideran_todas_las_clases_y_revalidan_al_registrar(): void
    {
        ClaseDeudor::where('codigo', 'concesiones')->firstOrFail()->configuracionMora->update(['temprana_hasta' => 30]);
        $deuda = $this->deuda();
        $temprana = RangoMora::where('nivel', 1)->firstOrFail();
        $inicial = RangoMora::where('nivel', 2)->firstOrFail();
        $accion1 = ConfiguracionAccionMora::factory()->create(['rango_mora_id' => $temprana->id, 'canal_id' => null]);
        $accion2 = ConfiguracionAccionMora::factory()->create(['rango_mora_id' => $inicial->id, 'canal_id' => null]);
        $respuesta = $this->getJson('/api/deudas/'.$deuda->id.'/acciones-disponibles')->assertOk()
            ->assertJsonPath('segmento', null)->assertJsonCount(2, 'acciones');
        $acciones = collect($respuesta->json('acciones'))->keyBy('tipo_accion_id');
        $this->assertSame('Hogar estudiantil', $acciones[$accion1->tipo_accion_id]['clasificaciones'][0]['nombre']);
        $this->assertSame('Concesiones', $acciones[$accion2->tipo_accion_id]['clasificaciones'][0]['nombre']);
        $this->actingAs($usuario = $this->usuarioCon('ver_cartera', 'registrar_acciones'));
        $datos = ['deuda_id' => $deuda->id, 'tipo_accion_id' => $accion2->tipo_accion_id, 'canal_id' => null,
            'hubo_respuesta' => false, 'descripcion' => 'Gestión manual de prueba'];
        $this->postJson('/api/gestiones', $datos)->assertSuccessful();
        $this->assertDatabaseHas('acciones', ['deuda_id' => $deuda->id, 'user_id' => $usuario->id,
            'tipo_accion_id' => $accion2->tipo_accion_id, 'descripcion' => 'Gestión manual de prueba']);
        ClaseDeudor::where('codigo', 'concesiones')->firstOrFail()->configuracionMora->update(['temprana_hasta' => 90]);
        $this->postJson('/api/gestiones', $datos)->assertUnprocessable();
        $this->assertDatabaseCount('acciones', 1);
    }

    public function test_dos_clases_en_el_mismo_segmento_no_duplican_subtotales_y_conservan_nulos_y_negativos(): void
    {
        $deuda = $this->deuda();
        $deuda->update(['importe_vencido' => '-10.25']);
        $sinImporte = $this->deuda();
        $sinImporte->update(['importe_vencido' => null]);
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('padrones', 2)
            ->assertJsonPath('sin_importe', 1)->assertJsonPath('deuda_vencida', '-10.25')
            ->assertJsonCount(1, 'segmentos')->assertJsonPath('segmentos.0.padrones', 2)
            ->assertJsonPath('segmentos.0.deuda_vencida', '-10.25');
    }

    public function test_reglas_editadas_y_exclusion_cambian_filtros_y_explicaciones(): void
    {
        $deuda = $this->deuda(45, ' fac ', '008000; 07502 texto');
        $clase = ClaseDeudor::where('codigo', 'concesiones')->firstOrFail();
        $this->getJson('/api/cartera?clasificacion_deudor=concesiones')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/configuracion/clasificaciones-mora/'.$clase->id, [
            'version' => 1, 'nombre' => $clase->nombre, 'pad_tipo' => 'FAC', 'modo_codigos' => 'excluye',
            'codigos' => ['8000', '7502'], 'estado' => 'activo', 'configuracion' => null,
        ])->assertOk();
        $this->getJson('/api/cartera?clasificacion_deudor=concesiones')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonCount(1, 'clasificaciones_deudor')
            ->assertJsonPath('clasificaciones_deudor.0.codigo', 'hogar_estudiantil');
        $deuda->update(['tributos_informados' => 'texto']);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('clasificacion_explicacion.motivo',
            'Los tributos informados no contienen códigos numéricos válidos.');
    }

    public function test_rango_especifico_cambia_al_pasar_el_dia_en_uruguay_sin_escribir(): void
    {
        ClaseDeudor::where('codigo', 'concesiones')->firstOrFail()->configuracionMora->update(['temprana_hasta' => 30]);
        $this->travelTo(Carbon::parse('2026-11-03 23:59:00', 'America/Montevideo'));
        $deuda = $this->deuda(30, 'FAC', '8000');
        $original = $deuda->fresh()->getRawOriginal();
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('clasificaciones_deudor.0.segmento.nivel', 1);
        $this->travelTo(Carbon::parse('2026-11-04 03:00:00', 'UTC'));
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('dias_mora', 31)
            ->assertJsonPath('clasificaciones_deudor.0.segmento.nivel', 2);
        $this->assertSame($original, $deuda->fresh()->getRawOriginal());
    }

    public function test_el_umbral_de_365_dias_no_depende_del_aniversario_en_anio_bisiesto(): void
    {
        $this->travelTo(Carbon::parse('2025-02-28 12:00:00', 'America/Montevideo'));
        $deuda = $this->deuda(365, 'CIU', '201');
        $deuda->update(['fecha_primera_vencida' => '2024-02-29']);
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()->assertJsonPath('dias_mora', 365)
            ->assertJsonPath('clasificaciones_deudor.0.segmento.nivel', 3);
    }
}
