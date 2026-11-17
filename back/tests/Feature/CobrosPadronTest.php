<?php

namespace Tests\Feature;

use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Padron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CobrosPadronTest extends TestCase
{
    use RefreshDatabase;

    private function lector(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario);
    }

    private function cobro(int $fuente, string $cm, array $cambios = []): int
    {
        return DB::table('cobros_informados')->insertGetId(array_replace([
            'fuente_id' => $fuente, 'cm' => $cm, 'numero_cobro' => '9223372036854775807',
            'fecha_cobro' => '2026-10-20', 'hora_cobro' => null, 'importe_informado' => '9007199254740993.12',
            'primera_consulta_en' => now(), 'ultima_consulta_en' => now(),
        ], $cambios));
    }

    private function observar(int $fuente, ?int $cobro, string $cm, string $resultado, array $incidencias): void
    {
        $id = DB::table('importaciones_cobros')->insertGetId([
            'fuente_id' => $fuente, 'endpoint' => 'facturas/canceladas', 'fecha_desde' => '2026-10-20',
            'fecha_hasta' => '2026-10-21', 'estado' => 'con_incidencias', 'parametros' => '{}', 'fecha_inicio' => now(),
        ]);
        DB::table('observaciones_cobros')->insert([
            'importacion_id' => $id, 'pagina' => 1, 'posicion' => 1, 'cobro_informado_id' => $cobro,
            'datos' => json_encode(['CM' => $cm, 'PERSONA' => 'Nombre privado', 'DOCUMENTO' => '12345678']),
            'resultado' => $resultado, 'incidencias' => json_encode($incidencias), 'consultado_en' => now(),
        ]);
    }

    public function test_exige_usuario_activo_permiso_y_padron_existente(): void
    {
        $padron = Padron::factory()->create();
        $url = "/api/padrones/{$padron->id}/cobros";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar'))->getJson($url)->assertForbidden();
        $usuario = $this->usuarioCon('ver_cartera');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario)->getJson('/api/padrones/999999/cobros')->assertNotFound();
        $this->getJson($url.'?page=0')->assertUnprocessable();
        $usuario->forceFill(['estado' => 'inactivo'])->save();
        $this->getJson($url)->assertForbidden();
    }

    public function test_identifica_por_origen_y_cm_sin_vinculo_no_filtra_titulares_ni_modifica_saldos(): void
    {
        $geopagos = Fuente::factory()->create(['nombre' => 'Geo Tributo']);
        $sucive = Fuente::factory()->create(['nombre' => 'SUCIVE']);
        $padron = Padron::factory()->create(['fuente_id' => $geopagos->id, 'cm' => '123']);
        $deuda = Deuda::factory()->vencida()->create(['padron_id' => $padron->id]);
        $original = $deuda->fresh()->getRawOriginal();
        $id = $this->cobro($geopagos->id, '123');
        $this->cobro($geopagos->id, '456');
        $this->cobro($sucive->id, '123');
        $this->observar($geopagos->id, $id, '000123', 'creadas', ['Padrón pendiente de vinculación.']);
        $this->lector();
        $r = $this->getJson("/api/padrones/{$padron->id}/cobros")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.importe_informado', '9007199254740993.12')
            ->assertJsonPath('data.0.numero_cobro', '9223372036854775807')
            ->assertJsonPath('data.0.hora_cobro', null)->assertJsonPath('data.0.otros_padrones', 1)
            ->assertJsonPath('data.0.vinculacion_pendiente', true)->assertJsonPath('fuente.nombre', 'Geo Tributo')
            ->assertJsonPath('ultima_observacion_padron.incidencias.0', 'Padrón pendiente de vinculación.');
        $this->assertStringNotContainsString('Nombre privado', $r->getContent());
        $this->assertStringNotContainsString('12345678', $r->getContent());
        $this->assertSame($original, $deuda->fresh()->getRawOriginal());
        $this->assertNull(DB::table('cobros_informados')->where('id', $id)->value('padron_id'));
    }

    public function test_pagina_por_fecha_conservando_importes_nulos_negativos_y_hora_sin_zona(): void
    {
        $fuente = Fuente::factory()->create();
        $padron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '123']);
        for ($dia = 1; $dia <= 11; $dia++) {
            $this->cobro($fuente->id, '123', ['fecha_cobro' => sprintf('2026-10-%02d', $dia),
                'importe_informado' => $dia === 11 ? null : '-0.01', 'hora_cobro' => $dia === 11 ? null : '23:59:00']);
        }
        $this->lector();
        $this->getJson("/api/padrones/{$padron->id}/cobros")->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('total', 11)->assertJsonPath('last_page', 2)->assertJsonPath('data.0.fecha_cobro', '2026-10-11')
            ->assertJsonPath('data.0.importe_informado', null)->assertJsonPath('data.1.importe_informado', '-0.01')
            ->assertJsonPath('data.1.hora_cobro', '23:59:00');
        $this->getJson("/api/padrones/{$padron->id}/cobros?page=2")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.fecha_cobro', '2026-10-01');
    }

    public function test_distingue_sin_consultas_sin_cobros_y_observacion_rechazada(): void
    {
        $fuente = Fuente::factory()->create();
        $padron = Padron::factory()->create(['fuente_id' => $fuente->id, 'cm' => '123']);
        $this->lector();
        $this->getJson("/api/padrones/{$padron->id}/cobros")->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('ultima_consulta_origen', null)->assertJsonPath('ultima_observacion_padron', null);
        $this->observar($fuente->id, null, '123', 'rechazadas', ['CM repetido en el período.']);
        $this->getJson("/api/padrones/{$padron->id}/cobros")->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('ultima_consulta_origen.estado', 'con_incidencias')
            ->assertJsonPath('ultima_observacion_padron.resultado', 'rechazadas')
            ->assertJsonPath('ultima_observacion_padron.incidencias.0', 'CM repetido en el período.');
    }
}
