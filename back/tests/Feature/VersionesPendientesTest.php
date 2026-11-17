<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ImportadorPendientes;
use App\Integrations\Institucional\JsonInstitucional;
use App\Models\Deuda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VersionesPendientesTest extends TestCase
{
    use RefreshDatabase;

    private ResponseSequence $respuestas;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
        $this->respuestas = Http::fakeSequence();
    }

    private function fila(array $cambios = []): array
    {
        return array_replace(['CM' => 123, 'NUMERO_PADRON' => '00123', 'PERSONA' => 'Persona ficticia',
            'DOCUMENTO' => '12345672', 'IMPORTE_DEUDA' => '12.34', 'DEUDA_DESDE' => '2025-01-01',
            'ULTIMO_VENCIMIENTO' => '2026-01-01', 'CONVENIO' => 'NO'], $cambios);
    }

    private function importar(mixed $fila, string $origen = 'Geo Tributo'): array
    {
        $this->respuestas->push(['data' => [$fila], 'meta' => ['total' => 1,
            'current_page' => 1, 'per_page' => 1000, 'last_page' => 1, 'has_more' => false]]);

        return app(ImportadorPendientes::class)->importarOrigen($origen);
    }

    public function test_consultas_repetidas_cambios_y_reaparicion_conservan_la_secuencia(): void
    {
        $this->travelTo(now()->startOfSecond());
        $a = $this->importar($this->fila());
        $this->travel(1)->day();
        $b = $this->importar(array_reverse($this->fila(), true));
        $this->assertSame(1, $b['resumen']['sin_cambios']);
        $this->assertTrue(Deuda::first()->actualizado_institucional_en->equalTo(now()));
        $c = $this->importar($this->fila(['CAMPO_NUEVO' => 'cambio sin proyección']));
        $d = $this->importar($this->fila());
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 2);
        $this->assertDatabaseCount('observaciones_institucionales', 4);
        $consultas = DB::table('observaciones_institucionales')->orderBy('id')->get();
        $this->assertSame([$a['id'], $b['id'], $c['id'], $d['id']], $consultas->pluck('importacion_id')->all());
        $this->assertSame($consultas[0]->version_id, $consultas[1]->version_id);
        $this->assertSame($consultas[0]->version_id, $consultas[3]->version_id);
        $this->assertNotSame($consultas[0]->version_id, $consultas[2]->version_id);
        $this->assertFalse(Schema::hasColumn('observaciones_institucionales', 'datos'));
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/cartera/'.Deuda::first()->id)->assertOk()
            ->assertJsonPath('observacion_institucional.version_id', $consultas[3]->version_id);
    }

    public function test_tipos_nulos_vacios_ausencias_y_origenes_no_se_confunden(): void
    {
        $filas = [$this->fila()];
        foreach ([null, '', 0, '0', false, [], (object) []] as $valor) {
            $filas[] = $this->fila(['EXTRA' => $valor]);
        }
        foreach ($filas as $fila) {
            $this->assertNotSame('error', $this->importar($fila)['estado']);
        }
        $this->importar($filas[0], 'SUCIVE');
        $this->importar($this->fila(['CM' => 456]));
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 10);
    }

    public function test_rechazados_sin_identidad_conservan_evidencia_independiente(): void
    {
        foreach ([['CM' => 'inválido'], ['CM' => 'inválido'], null, [], 'texto'] as $fila) {
            $this->assertSame('con_incidencias', $this->importar($fila)['estado']);
        }
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 5);
        $this->assertDatabaseCount('observaciones_institucionales', 5);
        $this->assertDatabaseCount('deudas', 0);
        $this->assertSame(5, DB::table('observaciones_institucionales')->whereNull('cm')->where('resultado', 'pendiente')->count());
    }

    public function test_json_conserva_precision_estructura_y_orden_de_listas(): void
    {
        $a = '{"z":123456789.123456789,"a":{"b":null,"a":[]},"s":"á/","n":123456789012345678901234567890}';
        $b = '{"n":123456789012345678901234567890,"s":"\u00e1\/","a":{"a":[],"b":null},"z":123456789.123456789}';
        $this->assertSame(JsonInstitucional::canonicalizar($a), JsonInstitucional::canonicalizar($b));
        $this->assertStringContainsString('123456789.123456789', JsonInstitucional::canonicalizar($a));
        $this->assertSame([JsonInstitucional::canonicalizar($a), '[]', '{}', 'null'],
            JsonInstitucional::filas('{"data":['.$a.',[],{},null],"meta":{"total":4}}'));
        $this->assertNotSame(JsonInstitucional::canonicalizar('[1,2]'), JsonInstitucional::canonicalizar('[2,1]'));
        $this->assertNotSame(JsonInstitucional::canonicalizar('1'), JsonInstitucional::canonicalizar('"1"'));
        $this->assertSame('{"a":1,"a":2,"z":0}', JsonInstitucional::canonicalizar('{"a":1,"z":0,"a":2}'));
    }

    public function test_migracion_y_reversion_preservan_consultas_vinculos_e_incidencias(): void
    {
        $this->importar($this->fila());
        $this->importar($this->fila());
        $this->importar(['CM' => 'inválido']);
        $this->importar(['CM' => 'inválido']);
        $migracion = require database_path('migrations/2026_11_16_120000_versionar_json_de_pendientes.php');
        $migracion->down();
        // Historial anterior a la iteración: números convertidos a texto, más de un lote de migración.
        $base = (array) DB::table('observaciones_institucionales')->orderBy('id')->first();
        unset($base['id']);
        $base['datos'] = '{"CM":"123","CANT_FACT_VENC":"3","IMPORTE_DEUDA":"12.34"}';
        for ($posicion = 2; $posicion <= 502; $posicion++) {
            DB::table('observaciones_institucionales')->insert([...$base, 'posicion' => $posicion]);
        }
        $antes = DB::table('observaciones_institucionales')->orderBy('id')->get();
        $migracion->up();
        $despues = DB::table('observaciones_institucionales as o')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')
            ->orderBy('o.id')->get(['o.*', 'v.datos']);
        foreach ($antes as $indice => $consulta) {
            foreach ((array) $consulta as $campo => $valor) {
                $this->assertSame($campo === 'datos' ? JsonInstitucional::canonicalizar($valor) : $valor, $despues[$indice]->$campo);
            }
        }
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 4);
        $this->assertDatabaseCount('observaciones_institucionales', 505);
    }

    public function test_historial_paginado_respeta_origen_incluye_rechazos_y_exige_permiso(): void
    {
        $this->importar($this->fila());
        $deuda = Deuda::first();
        for ($i = 0; $i < 10; $i++) {
            $this->importar($this->fila());
        }
        $this->importar($this->fila(['IMPORTE_DEUDA' => 'inválido']));
        $this->importar($this->fila(), 'SUCIVE');
        $url = '/api/padrones/'.$deuda->padron_id.'/historial-pendientes';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->usuarioCon());
        $this->getJson($url)->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $respuesta = $this->getJson($url)->assertOk()->assertJsonPath('total', 12)
            ->assertJsonCount(10, 'data')->assertJsonPath('data.0.resultado', 'pendiente')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('inválido', json_decode($respuesta->json('data.0.datos_json'), true)['IMPORTE_DEUDA']);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($url.'?page=0')->assertUnprocessable();
    }
}
