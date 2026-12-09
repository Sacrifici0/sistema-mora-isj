<?php

namespace Tests\Feature;

use App\Integrations\Institucional\ImportadorPendientes;
use App\Models\Contacto;
use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Padron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IteracionUnoPendientesTest extends TestCase
{
    use RefreshDatabase;

    private ResponseSequence $respuestas;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
        $this->respuestas = Http::fakeSequence();
    }

    private function importar(array $cambios = [], string $origen = 'Geo Tributo'): array
    {
        $fila = array_replace([
            'CM' => '123', 'NUMERO_PADRON' => '456', 'DOCUMENTO' => '12345672', 'PERSONA' => 'Persona ficticia',
            'IMPORTE_DEUDA' => '123.45', 'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-01-01',
            'CANT_FACT_VENC' => 3, 'CANT_FACT_CON_DEUDA' => 2, 'ANIO_DESDE' => 2025, 'ANIO_HASTA' => 2026,
            'CANT_ANIOS_DEUDA' => 2, 'DEUDA_FACTURAS' => '999999999999.99', 'SALDO_A_FAVOR' => '0.00',
            'CREDITO_DESCONTADO' => '-0.01', 'DIRECCION' => 'Calle de prueba', 'NUMERO_PUERTA' => '0012 bis',
            'COD_CONTRIBUYENTE' => 'NO-IDENTIFICA', 'TELEFONO' => '099 123 456', 'EMAIL' => 'persona@example.test',
        ], $cambios);
        $this->respuestas->push(['data' => [$fila], 'meta' => [
            'total' => 1, 'current_page' => 1, 'per_page' => 1000, 'last_page' => 1, 'has_more' => false,
        ]]);

        return app(ImportadorPendientes::class)->importarOrigen($origen);
    }

    public function test_campos_de_ambos_origenes_son_exactos_y_reimportar_no_duplica(): void
    {
        foreach (['Geo Tributo', 'SUCIVE'] as $origen) {
            $this->assertSame('ok', $this->importar([], $origen)['estado']);
            $this->assertSame(1, $this->importar([], $origen)['resumen']['sin_cambios']);
        }
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertDatabaseCount('padrones', 2);
        $this->assertDatabaseCount('deudas', 2);
        $this->assertDatabaseCount('contactos', 2);
        $this->assertDatabaseCount('contactos_institucionales', 4);
        $deuda = Deuda::first();
        $this->assertSame('999999999999.99', $deuda->deuda_facturas);
        $this->assertSame('0.00', $deuda->saldo_a_favor);
        $this->assertSame('-0.01', $deuda->credito_descontado);
        $this->assertSame('123.45', $deuda->importe_vencido);
        $this->assertNull($deuda->importe_total);
        $this->assertNull(Contribuyente::first()->codigo_contribuyente);
        $this->assertDatabaseHas('padrones', ['direccion' => 'Calle de prueba', 'numero_puerta' => '0012 bis']);
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/contribuyentes/'.Contribuyente::first()->id.'/contactos')->assertOk()
            ->assertJsonCount(2)->assertJsonCount(2, '0.origenes')->assertJsonCount(2, '1.origenes');
        foreach (Padron::pluck('id') as $padronId) {
            $this->getJson("/api/padrones/{$padronId}/contactos")->assertOk()->assertJsonCount(2);
        }
        $this->getJson('/api/cartera/'.$deuda->id)->assertOk()
            ->assertJsonPath('cant_fact_venc', 3)->assertJsonPath('anio_hasta', 2026)
            ->assertJsonPath('deuda_facturas', '999999999999.99')
            ->assertJsonPath('padron.direccion', 'Calle de prueba')
            ->assertJsonPath('observacion_institucional.datos.COD_CONTRIBUYENTE', 'NO-IDENTIFICA');
        $this->getJson('/api/padrones/'.$deuda->padron_id)->assertOk()
            ->assertJsonPath('data.deudas.0.credito_descontado', '-0.01');
    }

    public function test_ficha_agrupa_padrones_y_contactos_del_contribuyente(): void
    {
        $this->importar();
        $this->importar(['CM' => '124']);
        $persona = Contribuyente::firstOrFail();
        $padron = $persona->padrones()->firstOrFail();
        $otro = Padron::factory()->create();
        foreach ([$padron, $otro] as $propietario) {
            Contacto::create(['padron_id' => $propietario->id, 'tipo' => 'Celular', 'valor' => '099000000']);
        }
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $ruta = "/api/contribuyentes/{$persona->id}";
        $this->getJson($ruta)->assertOk()->assertJsonCount(2, 'data.padrones')
            ->assertJsonPath('data.padrones.0.deudas.0.credito_descontado', '-0.01')
            ->assertJsonCount(1, 'data.padrones.1.deudas');
        $this->getJson($ruta.'/contactos?incluir_padrones=1')->assertOk()
            ->assertJsonCount(3)->assertJsonCount(2, '0.origenes')->assertJsonCount(2, '1.origenes')
            ->assertJsonPath('2.padron.id', $padron->id);
        $this->getJson($ruta.'/contactos')->assertOk()->assertJsonCount(2);
    }

    public function test_vacios_invalidos_y_cero_no_destruyen_el_ultimo_valor(): void
    {
        $this->importar();
        $resultado = $this->importar([
            'CANT_FACT_VENC' => 0, 'CANT_FACT_CON_DEUDA' => -1, 'ANIO_DESDE' => null,
            'DEUDA_FACTURAS' => '', 'SALDO_A_FAVOR' => '1000000000000.00', 'CREDITO_DESCONTADO' => ['invalido'],
            'DIRECCION' => '', 'NUMERO_PUERTA' => null, 'TELEFONO' => null, 'EMAIL' => '',
        ]);
        $this->assertSame('con_incidencias', $resultado['estado']);
        $deuda = Deuda::first();
        $this->assertSame(0, $deuda->cant_fact_venc);
        $this->assertSame(2, $deuda->cant_fact_con_deuda);
        $this->assertSame(2025, $deuda->anio_desde);
        $this->assertSame('999999999999.99', $deuda->deuda_facturas);
        $this->assertSame('0.00', $deuda->saldo_a_favor);
        $this->assertSame('-0.01', $deuda->credito_descontado);
        $this->assertSame('no_informado', $deuda->estado_campos_institucionales['anio_desde']);
        $this->assertSame('invalido', $deuda->estado_campos_institucionales['credito_descontado']);
        $this->assertDatabaseHas('padrones', ['direccion' => 'Calle de prueba', 'numero_puerta' => '0012 bis']);
        $this->assertDatabaseCount('contactos', 2);
        $datos = json_decode(DB::table('observaciones_institucionales as o')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')->orderByDesc('o.id')->value('v.datos'), true);
        $this->assertSame('', $datos['DEUDA_FACTURAS']);
        $this->assertNull($datos['ANIO_DESDE']);
    }

    public function test_contactos_sin_identidad_y_discrepantes_son_visibles_sin_asignarlos_al_titular(): void
    {
        $this->importar(['DOCUMENTO' => null]);
        $padron = Padron::first();
        $this->assertNull($padron->contribuyente_id);
        $this->assertSame(2, Contacto::whereNull('contribuyente_id')->count());
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/padrones/'.$padron->id.'/contactos')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.fuente.nombre', 'Geo Tributo')->assertJsonPath('0.titular_descripcion', 'Persona ficticia');
        $this->getJson('/api/cartera?con_contacto=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.tiene_contacto', true);
        $this->getJson('/api/cartera?con_contacto=0')->assertOk()->assertJsonCount(0, 'data');
        $this->importar();
        $persona = $padron->fresh()->contribuyente_id;
        $this->assertNotNull($persona);
        $this->importar(['DOCUMENTO' => null, 'PERSONA' => 'Otra persona', 'EMAIL' => 'otra@example.test', 'TELEFONO' => '098111222']);
        $this->assertSame($persona, $padron->fresh()->contribuyente_id);
        $this->assertDatabaseHas('contactos', ['valor' => 'otra@example.test', 'padron_id' => $padron->id, 'contribuyente_id' => null]);
        $this->assertDatabaseCount('contribuyentes', 1);
    }

    public function test_crud_y_reimportacion_respetan_correcciones_bajas_y_permisos(): void
    {
        $this->importar();
        $padron = Padron::first();
        $correo = Contacto::where('tipo', 'Email')->first();
        $telefono = Contacto::where('tipo', 'Llamada')->first();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->putJson('/api/contactos/'.$correo->id, ['tipo' => 'Email', 'valor' => 'corregido@example.test'])->assertForbidden();
        $this->deleteJson('/api/contactos/'.$telefono->id)->assertForbidden();
        $this->postJson('/api/contactos/'.$telefono->id.'/reactivar')->assertForbidden();
        $this->postJson('/api/padrones/'.$padron->id.'/contactos', ['tipo' => 'Email', 'valor' => 'nuevo@example.test'])->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera', 'editar_contactos'));
        $this->putJson('/api/contactos/'.$correo->id, ['tipo' => 'Email', 'valor' => 'corregido@example.test', 'principal' => true])->assertOk();
        $this->deleteJson('/api/contactos/'.$telefono->id)->assertUnprocessable();
        $this->deleteJson('/api/contactos/'.$telefono->id, ['motivo_baja' => 'Número incorrecto'])->assertNoContent();
        $this->importar();
        $this->importar(['TELEFONO' => '099-123-456', 'EMAIL' => 'PERSONA@example.test']);
        $this->assertDatabaseCount('contactos', 2);
        $this->assertDatabaseHas('contactos', ['id' => $correo->id, 'valor' => 'corregido@example.test', 'principal' => true]);
        $this->assertDatabaseHas('contactos', ['id' => $telefono->id, 'estado' => 'baja']);
        $this->putJson('/api/contactos/'.$telefono->id, ['tipo' => 'Llamada', 'valor' => '099999999'])->assertUnprocessable();
        $this->postJson('/api/padrones/'.$padron->id.'/contactos', ['tipo' => 'Email', 'valor' => 'CORREGIDO@example.test'])->assertUnprocessable();
        $nuevo = $this->postJson('/api/padrones/'.$padron->id.'/contactos', ['tipo' => 'Email', 'valor' => 'nuevo@example.test'])->assertCreated()->json('id');
        $this->putJson('/api/contactos/'.$nuevo, ['tipo' => 'Email', 'valor' => 'no-es-correo'])->assertUnprocessable();
        $this->deleteJson('/api/contactos/'.$nuevo, ['motivo_baja' => 'Correo en desuso'])->assertNoContent();
        $this->assertDatabaseHas('auditorias', ['entidad' => 'contactos', 'entidad_id' => $correo->id, 'tipo_operacion' => 'ACTUALIZAR']);
        $this->assertDatabaseHas('auditorias', ['entidad' => 'contactos', 'entidad_id' => $telefono->id, 'accion' => 'Dar de baja contacto']);
        $this->assertSame('Número incorrecto', $telefono->fresh()->motivo_baja);
        $this->postJson('/api/contactos/'.$telefono->id.'/reactivar')->assertNoContent();
        $this->assertDatabaseHas('contactos', ['id' => $telefono->id, 'estado' => 'activo', 'principal' => false, 'motivo_baja' => null]);
        $this->assertDatabaseHas('auditorias', ['entidad' => 'contactos', 'entidad_id' => $telefono->id, 'accion' => 'Reactivar contacto']);
        $this->postJson('/api/contribuyentes/'.$padron->contribuyente_id.'/contactos', ['tipo' => 'Llamada', 'valor' => '091222333'])->assertCreated();
        $this->getJson('/api/contribuyentes/'.$padron->contribuyente_id.'/contactos')->assertOk()->assertJsonCount(3);
    }

    public function test_historial_conserva_al_creador_original_despues_de_la_reactivacion(): void
    {
        $persona = Contribuyente::factory()->create();
        $ruta = '/api/contribuyentes/'.$persona->id.'/contactos';
        $creador = $this->usuarioCon('ver_cartera', 'editar_contactos');
        $this->actingAs($creador);
        $id = $this->postJson($ruta, ['tipo' => 'Email', 'valor' => 'prueba@example.test'])->assertCreated()->json('id');
        $operador = $this->usuarioCon('ver_cartera', 'editar_contactos');
        $this->actingAs($operador);
        $this->deleteJson('/api/contactos/'.$id, ['motivo_baja' => 'Sin uso'])->assertNoContent();
        $this->postJson('/api/contactos/'.$id.'/reactivar')->assertNoContent();
        $this->getJson($ruta.'/historial')->assertOk()->assertJsonPath('0.creador', $creador->name)
            ->assertJsonPath('0.eventos.0.responsable', $creador->name)->assertJsonPath('0.eventos.1.motivo', 'Sin uso')
            ->assertJsonPath('0.eventos.2.accion', 'Reactivación')->assertJsonPath('0.eventos.2.responsable', $operador->name);
    }

    public function test_contacto_local_coincidente_conserva_procedencia_y_no_se_recrea_tras_editarlo(): void
    {
        $persona = Contribuyente::create(['nombre' => 'Persona ficticia', 'documento' => '12345672']);
        $local = $persona->contactos()->create(['tipo' => 'Email', 'valor' => 'persona@example.test', 'principal' => true]);
        $this->importar(['TELEFONO' => null]);
        $this->assertDatabaseCount('contactos', 1);
        $padron = Padron::first();
        $this->actingAs($this->usuarioCon('ver_cartera', 'editar_contactos'));
        $this->getJson('/api/padrones/'.$padron->id.'/contactos')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.origenes.0.fuente.nombre', 'Geo Tributo')->assertJsonPath('0.principal', true);
        $this->putJson('/api/contactos/'.$local->id, ['tipo' => 'Email', 'valor' => 'local-corregido@example.test'])->assertOk();
        $this->importar(['TELEFONO' => null]);
        $this->assertDatabaseCount('contactos', 1);
        $this->assertSame('local-corregido@example.test', $local->fresh()->valor);
        $this->deleteJson('/api/contactos/'.$local->id, ['motivo_baja' => 'Dirección incorrecta'])->assertNoContent();
        $this->importar(['TELEFONO' => null]);
        $this->assertSame('baja', $local->fresh()->estado);
        $this->assertDatabaseCount('contactos', 1);
    }
}
