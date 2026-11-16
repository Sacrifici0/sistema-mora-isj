<?php

namespace Tests\Feature;

use App\Integrations\Institucional\CobroInstitucional;
use App\Models\Deuda;
use App\Models\Fuente;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModeloCobrosInformadosTest extends TestCase
{
    use RefreshDatabase;

    private function fila(array $cambios = []): array
    {
        return array_replace(['CM' => '000123', 'NUMERO_COBRO' => '9223372036854775807',
            'FECHA_COBRO' => '2026-10-01', 'IMPORTE_TOTAL' => '9007199254740993.12'], $cambios);
    }

    private function guardar(int $fuente, array $cambios = []): int
    {
        return DB::table('cobros_informados')->insertGetId([
            ...CobroInstitucional::proyectar($this->fila($cambios)),
            'fuente_id' => $fuente, 'primera_consulta_en' => now(), 'ultima_consulta_en' => now(),
        ]);
    }

    public function test_proyeccion_preserva_precision_nulos_signo_y_precision_de_fecha(): void
    {
        $this->assertSame(['cm' => '123', 'numero_cobro' => '9223372036854775807',
            'fecha_cobro' => '2026-10-01', 'hora_cobro' => null,
            'importe_informado' => '9007199254740993.12', 'motivo_anulacion' => null], CobroInstitucional::proyectar($this->fila()));
        $datos = CobroInstitucional::proyectar($this->fila(['FECHA_COBRO' => '2026-10-01 14:30:00', 'IMPORTE_TOTAL' => '-0.01']));
        $this->assertSame('14:30:00', $datos['hora_cobro']);
        $this->assertSame('-0.01', $datos['importe_informado']);
        $this->assertNull(CobroInstitucional::proyectar($this->fila(['IMPORTE_TOTAL' => null]))['importe_informado']);
        foreach ([['FECHA_COBRO' => '2026-02-30'], ['FECHA_COBRO' => '2026-10-01 24:00:00'],
            ['CM' => null], ['NUMERO_COBRO' => 1.5], ['IMPORTE_TOTAL' => 12.34],
            ['IMPORTE_TOTAL' => '0.001'], ['IMPORTE_TOTAL' => '1000000000000000000.00']] as $cambio) {
            $this->assertNotEmpty(CobroInstitucional::validar($this->fila($cambio)));
        }
    }

    public function test_cobros_compartidos_y_padrones_ausentes_no_crean_ni_modifican_deudas(): void
    {
        $deuda = Deuda::factory()->vencida()->create();
        $original = $deuda->fresh()->getRawOriginal();
        $padrones = DB::table('padrones')->count();
        $geopagos = Fuente::factory()->create();
        $sucive = Fuente::factory()->create();
        $id = $this->guardar($geopagos->id);
        $this->guardar($geopagos->id, ['CM' => '456']);
        $this->guardar($sucive->id);
        $this->guardar($geopagos->id, ['FECHA_COBRO' => '2026-10-02', 'IMPORTE_TOTAL' => null]);
        $this->assertDatabaseCount('cobros_informados', 4);
        $this->assertSame('9007199254740993.12', DB::table('cobros_informados')->where('id', $id)->value('importe_informado'));
        $this->assertSame(4, DB::table('cobros_informados')->whereNull('padron_id')->count());
        $this->assertDatabaseCount('padrones', $padrones);
        $this->assertDatabaseCount('deudas', 1);
        $this->assertSame($original, $deuda->fresh()->getRawOriginal());
    }

    public function test_identidad_impide_duplicar_la_misma_asociacion_aunque_cambie_la_hora(): void
    {
        $fuente = Fuente::factory()->create();
        $this->guardar($fuente->id);
        $this->expectException(QueryException::class);
        $this->guardar($fuente->id, ['CM' => 123, 'FECHA_COBRO' => '2026-10-01 14:30:00']);
    }

    public function test_observaciones_conservan_relecturas_y_filas_invalidas_sin_vinculo(): void
    {
        $fuente = Fuente::factory()->create();
        $cobro = $this->guardar($fuente->id);
        foreach (['2026-10-01', '2026-09-30'] as $desde) {
            $importacion = DB::table('importaciones_cobros')->insertGetId([
                'fuente_id' => $fuente->id, 'endpoint' => 'facturas/canceladas',
                'fecha_desde' => $desde, 'fecha_hasta' => '2026-10-02',
                'parametros' => json_encode(['fecha_desde' => $desde, 'fecha_hasta' => '2026-10-02']),
                'fecha_inicio' => now(),
            ]);
            $datos = $this->fila(['PERSONA' => null, 'BLOCK' => '', 'CAMPO_NUEVO' => 'original']);
            DB::table('observaciones_cobros')->insert([
                'importacion_id' => $importacion, 'pagina' => 1, 'posicion' => 1,
                'cobro_informado_id' => $cobro, 'datos' => json_encode($datos),
                'incidencias' => '[]', 'resultado' => 'sin_cambios', 'consultado_en' => now(),
            ]);
            DB::table('observaciones_cobros')->insert([
                'importacion_id' => $importacion, 'pagina' => 1, 'posicion' => 2,
                'datos' => json_encode(['CM' => null]), 'incidencias' => json_encode(['CM ausente.']),
                'resultado' => 'invalida', 'consultado_en' => now(),
            ]);
        }
        $this->assertDatabaseCount('cobros_informados', 1);
        $this->assertDatabaseCount('observaciones_cobros', 4);
        $this->assertSame($datos, json_decode(DB::table('observaciones_cobros')->orderBy('id')->value('datos'), true));
    }
}
