<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Padron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CobrosTest extends TestCase
{
    use RefreshDatabase;

    private function cobro(Fuente $fuente, string $cm, array $cambios = []): int
    {
        return DB::table('cobros_informados')->insertGetId(array_replace([
            'fuente_id' => $fuente->id, 'cm' => $cm, 'numero_cobro' => '1001', 'fecha_cobro' => '2026-10-20',
            'hora_cobro' => '10:00:00', 'importe_informado' => '1500.50', 'motivo_anulacion' => 'PAGO', 'primera_consulta_en' => now(), 'ultima_consulta_en' => now(),
        ], $cambios));
    }

    public function test_exige_ver_cartera(): void
    {
        $this->getJson('/api/cobros')->assertUnauthorized();
        $this->actingAs($this->usuarioCon('ver_auditoria'))->getJson('/api/cobros')->assertForbidden();
        $this->getJson('/api/cobros/1')->assertForbidden();
    }

    public function test_lista_filtra_ordena_y_suma_solo_los_pagos(): void
    {
        $geo = Fuente::factory()->create(['nombre' => 'Geo Tributo']);
        $sucive = Fuente::factory()->create(['nombre' => 'SUCIVE']);
        $persona = Contribuyente::factory()->create(['nombre' => 'Ramírez Pons, Ana']);
        $padron = Padron::factory()->create(['fuente_id' => $geo->id, 'cm' => '123', 'contribuyente_id' => $persona->id]);
        $deuda = Deuda::factory()->vencida()->create(['padron_id' => $padron->id, 'fuente_id' => $geo->id]);
        $viejo = $this->cobro($geo, '123', ['numero_cobro' => '1', 'fecha_cobro' => '2026-09-01', 'padron_id' => $padron->id]);
        $nuevo = $this->cobro($geo, '123', ['numero_cobro' => '2', 'importe_informado' => '100.00', 'padron_id' => $padron->id]);
        $this->cobro($sucive, '999', ['numero_cobro' => '3', 'fecha_cobro' => '2026-08-01', 'importe_informado' => '9000.00', 'motivo_anulacion' => 'GENERADO POR ERROR DEL SISTEMA']);

        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/cobros')->assertOk()
            ->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.id', $nuevo)
            ->assertJsonPath('data.0.contribuyente.nombre', 'Ramírez Pons, Ana')->assertJsonPath('data.0.deuda_id', $deuda->id)
            ->assertJsonPath('importe_total', '1600.50');
        $this->getJson('/api/cobros?q=ramírez')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/cobros?estado=otro')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.es_pago', false)->assertJsonPath('importe_total', '0.00');
        $this->getJson('/api/cobros?estado=pago')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson("/api/cobros?fuente_id={$geo->id}&desde=2026-09-15")->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $nuevo);
        $this->getJson('/api/cobros?orden=importe&direccion=asc')->assertOk()->assertJsonPath('data.0.id', $nuevo);
        $this->getJson('/api/cobros?desde=2026-10-02&hasta=2026-10-01')->assertUnprocessable();
        $this->assertNotNull($viejo);
    }

    public function test_detalle_trae_gestiones_del_padron_sin_datos_crudos(): void
    {
        $geo = Fuente::factory()->create();
        $padron = Padron::factory()->create(['fuente_id' => $geo->id, 'cm' => '55']);
        $deuda = Deuda::factory()->vencida()->create(['padron_id' => $padron->id, 'fuente_id' => $geo->id]);
        $gestion = Accion::factory()->enFecha('2026-10-10 09:00:00')->create(['deuda_id' => $deuda->id]);
        $id = $this->cobro($geo, '55', ['padron_id' => $padron->id]);
        $importacion = DB::table('importaciones_cobros')->insertGetId([
            'fuente_id' => $geo->id, 'endpoint' => 'facturas/canceladas', 'fecha_desde' => '2026-10-20',
            'fecha_hasta' => '2026-10-21', 'estado' => 'con_incidencias', 'parametros' => '{}', 'fecha_inicio' => now(),
        ]);
        DB::table('observaciones_cobros')->insert([
            'importacion_id' => $importacion, 'pagina' => 1, 'posicion' => 1, 'cobro_informado_id' => $id,
            'datos' => json_encode(['CM' => '55', 'PERSONA' => 'Nombre privado', 'DOCUMENTO' => '12345678']),
            'resultado' => 'creadas', 'incidencias' => json_encode(['Importe con redondeo.']), 'consultado_en' => now(),
        ]);

        $r = $this->actingAs($this->usuarioCon('ver_cartera'))->getJson("/api/cobros/{$id}")->assertOk()
            ->assertJsonPath('incidencias.0', 'Importe con redondeo.')
            ->assertJsonPath('gestiones.0.id', $gestion->id)->assertJsonPath('gestiones.0.anterior_al_cobro', true);
        $this->assertStringNotContainsString('Nombre privado', $r->getContent());
        $this->getJson('/api/cobros/999999')->assertNotFound();
    }

    public function test_el_detalle_de_gestion_enlaza_el_primer_pago_posterior(): void
    {
        $geo = Fuente::factory()->create();
        $padron = Padron::factory()->create(['fuente_id' => $geo->id, 'cm' => '77']);
        $deuda = Deuda::factory()->vencida()->create(['padron_id' => $padron->id, 'fuente_id' => $geo->id]);
        $gestion = Accion::factory()->enFecha('2026-10-10 09:00:00')->create(['deuda_id' => $deuda->id]);
        $this->cobro($geo, '77', ['numero_cobro' => '1', 'fecha_cobro' => '2026-10-01', 'padron_id' => $padron->id]);
        $this->cobro($geo, '77', ['numero_cobro' => '2', 'fecha_cobro' => '2026-10-11', 'padron_id' => $padron->id, 'motivo_anulacion' => 'GENERADO POR ERROR DEL SISTEMA']);
        $posterior = $this->cobro($geo, '77', ['numero_cobro' => '3', 'fecha_cobro' => '2026-10-15', 'padron_id' => $padron->id]);
        $this->cobro($geo, '77', ['numero_cobro' => '4', 'fecha_cobro' => '2026-10-30', 'padron_id' => $padron->id]);

        $r = $this->actingAs($this->usuarioCon('ver_cartera'))->getJson("/api/gestiones/{$gestion->id}")->assertOk();
        $r->assertJsonPath('data.cobro_relacionado.id', $posterior);

        $sinCobro = Accion::factory()->enFecha('2026-11-05 09:00:00')->create(['deuda_id' => $deuda->id]);
        $this->getJson("/api/gestiones/{$sinCobro->id}")->assertOk()->assertJsonPath('data.cobro_relacionado', null);
    }
}
