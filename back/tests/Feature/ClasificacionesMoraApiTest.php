<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\ClaseDeudor;
use App\Models\Rol;
use App\Services\Auditoria\Auditor;
use Database\Seeders\AuthSeeder;
use Database\Seeders\ClasificacionesMoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ClasificacionesMoraApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/configuracion/clasificaciones-mora';

    private function datos(array $cambios = []): array
    {
        return array_replace([
            'nombre' => 'Nueva clasificación', 'descripcion' => 'Regla de prueba',
            'pad_tipo' => ' nuevo ', 'modo_codigos' => 'incluye', 'codigos' => ['0099', '100', '99'],
            'estado' => 'activo', 'configuracion' => ['temprana_hasta' => 30, 'inicial_hasta' => 364],
        ], $cambios);
    }

    private function preparar(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $this->actingAs($this->usuarioCon('administrar_clasificaciones_mora'));
    }

    public function test_todas_las_rutas_exigen_autenticacion_y_permiso_especifico(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        $id = ClaseDeudor::firstOrFail()->id;
        $rutas = [
            ['GET', self::URL], ['POST', self::URL], ['GET', self::URL."/$id"],
            ['PUT', self::URL."/$id"], ['PATCH', self::URL."/$id/estado"],
            ['GET', '/api/configuracion/mora-general'], ['PUT', '/api/configuracion/mora-general'],
        ];
        foreach ($rutas as [$metodo, $ruta]) {
            $this->json($metodo, $ruta)->assertUnauthorized();
        }
        $this->actingAs($this->usuarioCon('ver_cartera', 'administrar_tipos_accion', 'configurar_rangos'));
        foreach ($rutas as [$metodo, $ruta]) {
            $this->json($metodo, $ruta)->assertForbidden();
        }
    }

    public function test_alta_listado_detalle_edicion_estado_y_auditoria(): void
    {
        $this->preparar();
        $creada = $this->postJson(self::URL, $this->datos())->assertCreated()
            ->assertJsonPath('data.pad_tipo', 'NUEVO')
            ->assertJsonPath('data.codigos', ['100', '99'])
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.configuracion.rangos.2.dia_desde', 365);
        $id = $creada->json('data.id');
        $this->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 7);
        $this->getJson(self::URL."/$id")->assertOk()->assertJsonPath('data.nombre', 'Nueva clasificación');
        $this->putJson(self::URL."/$id", $this->datos([
            'version' => 1, 'nombre' => 'Nombre editado',
            'configuracion' => ['temprana_hasta' => 15, 'inicial_hasta' => 180],
        ]))->assertOk()->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.configuracion.rangos.2.dia_desde', 181);

        $auditoria = Auditoria::where('entidad', 'clasificacion_mora')->where('tipo_operacion', 'ACTUALIZAR')->firstOrFail();
        $this->assertSame(auth()->id(), $auditoria->user_id);
        $this->assertSame(30, $auditoria->valores_antes['configuracion']['temprana_hasta']);
        $this->assertSame(15, $auditoria->valores_despues['configuracion']['temprana_hasta']);
        $this->patchJson(self::URL."/$id/estado", ['estado' => 'inactivo', 'version' => 2])->assertOk()
            ->assertJsonPath('data.estado', 'inactivo')->assertJsonPath('data.version', 3);
        $this->patchJson(self::URL."/$id/estado", ['estado' => 'activo', 'version' => 3])->assertOk()
            ->assertJsonPath('data.version', 4);
        $this->assertDatabaseHas('clases_deudor', ['id' => $id, 'estado' => 'activo']);
    }

    public function test_edicion_obsoleta_no_sobrescribe_regla_rangos_ni_estado(): void
    {
        $this->preparar();
        $id = $this->postJson(self::URL, $this->datos())->json('data.id');
        $this->putJson(self::URL."/$id", $this->datos(['version' => 1, 'nombre' => 'Primera edición']))->assertOk();
        $this->putJson(self::URL."/$id", $this->datos(['version' => 1, 'nombre' => 'Segunda edición']))->assertConflict();
        $this->patchJson(self::URL."/$id/estado", ['estado' => 'inactivo', 'version' => 1])->assertConflict();
        $this->assertDatabaseHas('clases_deudor', ['id' => $id, 'nombre' => 'Primera edición', 'estado' => 'activo', 'version' => 2]);
        $this->assertSame(2, Auditoria::where('entidad', 'clasificacion_mora')->count());
    }

    public function test_guardado_sin_cambios_no_incrementa_version_ni_duplica_auditoria(): void
    {
        $this->preparar();
        $id = $this->postJson(self::URL, $this->datos())->json('data.id');
        $this->putJson(self::URL."/$id", $this->datos(['version' => 1]))->assertOk()->assertJsonPath('data.version', 1);
        $this->assertSame(1, Auditoria::where('entidad', 'clasificacion_mora')->count());
    }

    public function test_perfil_general_y_cambio_de_especifico_a_general(): void
    {
        $this->preparar();
        $url = '/api/configuracion/mora-general';
        $this->getJson($url)->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.inicial_hasta', 364);
        $this->putJson($url, ['version' => 1, 'temprana_hasta' => 60, 'inicial_hasta' => 200])->assertOk()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.rangos.2.dia_desde', 201);
        $this->putJson($url, ['version' => 1, 'temprana_hasta' => 90, 'inicial_hasta' => 364])->assertConflict();
        $this->putJson($url, ['version' => 2, 'temprana_hasta' => 60, 'inicial_hasta' => 200])->assertOk()
            ->assertJsonPath('data.version', 2);
        $id = $this->postJson(self::URL, $this->datos())->json('data.id');
        $this->putJson(self::URL."/$id", $this->datos(['version' => 1, 'configuracion' => null]))->assertOk()
            ->assertJsonPath('data.usa_configuracion_general', true)->assertJsonPath('data.configuracion', null);
        $this->assertDatabaseMissing('configuraciones_mora', ['clase_deudor_id' => $id]);
        $this->assertSame(1, Auditoria::where('entidad', 'configuracion_mora')->count());
        $this->assertSame(90, ClaseDeudor::where('codigo', 'ciu')->firstOrFail()->configuracionMora->temprana_hasta);
    }

    public function test_validaciones_y_duplicados_no_dejan_altas_parciales(): void
    {
        $this->preparar();
        foreach ([
            ['configuracion' => []],
            ['configuracion' => ['temprana_hasta' => 90, 'inicial_hasta' => 90]],
            ['configuracion' => ['temprana_hasta' => 30]],
            ['configuracion' => ['temprana_hasta' => -1, 'inicial_hasta' => 90]],
            ['configuracion' => ['temprana_hasta' => 1.5, 'inicial_hasta' => 90]],
            ['codigos' => ['abc']], ['codigos' => []], ['pad_tipo' => ''],
            ['modo_codigos' => 'otro'], ['estado' => 'otro'],
            ['pad_tipo' => 'FAC', 'codigos' => ['07503', '7502']],
        ] as $cambios) {
            $this->postJson(self::URL, $this->datos($cambios))->assertUnprocessable();
        }
        $this->assertDatabaseCount('clases_deudor', 6);
        $this->assertDatabaseCount('configuraciones_mora', 7);
        $this->assertSame(0, Auditoria::where('entidad', 'clasificacion_mora')->count());
    }

    public function test_fallo_de_auditoria_revierte_clase_y_perfil(): void
    {
        $this->preparar();
        $id = $this->postJson(self::URL, $this->datos())->json('data.id');
        $this->mock(Auditor::class)->shouldReceive('registrar')->once()->andThrow(new RuntimeException('Fallo simulado'));
        $this->withoutExceptionHandling();
        try {
            $this->putJson(self::URL."/$id", $this->datos([
                'version' => 1, 'nombre' => 'No debe persistir',
                'configuracion' => ['temprana_hasta' => 10, 'inicial_hasta' => 100],
            ]));
            $this->fail('La auditoría debía fallar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Fallo simulado', $e->getMessage());
        }
        $this->assertDatabaseHas('clases_deudor', ['id' => $id, 'nombre' => 'Nueva clasificación', 'version' => 1]);
        $this->assertDatabaseHas('configuraciones_mora', ['clase_deudor_id' => $id, 'temprana_hasta' => 30]);
    }

    public function test_sin_carga_general_informa_conflicto_y_revierte_alta(): void
    {
        $this->actingAs($this->usuarioCon('administrar_clasificaciones_mora'));
        $this->getJson('/api/configuracion/mora-general')->assertConflict();
        $this->postJson(self::URL, $this->datos(['configuracion' => null]))->assertConflict();
        $this->assertDatabaseCount('clases_deudor', 0);
    }

    public function test_semilla_asigna_permiso_solo_al_administrador(): void
    {
        $this->seed(AuthSeeder::class);
        foreach (Rol::with('permisos')->get() as $rol) {
            $this->assertSame($rol->nombre === 'ADMINISTRADOR', $rol->permisos->contains('nombre', 'administrar_clasificaciones_mora'));
        }
    }

    public function test_actualizacion_exige_version_y_no_permite_alterar_campos_internos(): void
    {
        $this->preparar();
        $clase = ClaseDeudor::where('codigo', 'ciu')->firstOrFail();
        $this->putJson(self::URL."/{$clase->id}", $this->datos())->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->patchJson(self::URL."/{$clase->id}/estado", [
            'version' => 1, 'estado' => 'inactivo', 'codigo' => 'otro', 'nombre' => 'No permitido',
        ])->assertOk()->assertJsonPath('data.codigo', 'ciu')->assertJsonPath('data.nombre', 'CIU');
        $this->getJson(self::URL.'/999999')->assertNotFound();
    }
}
