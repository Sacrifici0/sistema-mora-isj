<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class FacturasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba',
            'services.institucional.password' => 'prueba',
        ]);
        Http::preventStrayRequests();
    }

    #[Group('CAR-05')]
    public function test_consulta_por_cm_sin_padron_local_y_conserva_precision_y_filtros(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $respuesta = ['data' => [['factura_id' => '636193', 'monto' => '2440.49683']], 'meta' => ['total' => 1]];
        Http::fakeSequence()->push($respuesta)->push(['data' => [], 'meta' => ['total' => 0]]);
        $query = 'origen=Geo%20Tributo&cm=64300&estado=PENDIENTE&vencida=false&incluir_convenios=true';
        $this->getJson('/api/facturas?'.$query)->assertOk()->assertExactJson($respuesta);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://institucional.test/api/v1/utec/facturas?')
            && $r['cm'] === '64300' && $r['estado'] === 'PENDIENTE' && $r['vencida'] === 'false' && $r['incluir_convenios'] === 'true');
        $this->getJson('/api/facturas?cm=64300&origen=SUCIVE')->assertOk()->assertExactJson(['data' => [], 'meta' => ['total' => 0]]);
        Http::assertSent(fn ($r) => $r->url() === 'https://institucional.test/api/v1/utec/sucive/facturas?cm=64300');
    }

    #[Group('CAR-05')]
    public function test_falla_institucional_no_se_presenta_como_lista_vacia(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        Http::fakeSequence()->push('error interno', 500)->push(['error' => 'sin datos']);
        foreach ([1, 2] as $intento) {
            $this->getJson('/api/facturas?cm=64300&origen=SUCIVE')->assertStatus(502)->assertJsonMissingPath('data');
        }
    }

    public function test_consultas_invalidas_o_sin_permiso_no_llegan_a_la_fuente(): void
    {
        Http::fake();
        $this->actingAs($this->usuarioCon())->getJson('/api/facturas?cm=64300')->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera'))->getJson('/api/facturas?estado=xyz&vencida=x&incluir_convenios=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['cm', 'estado', 'vencida', 'incluir_convenios']);
        Http::assertNothingSent();
    }
}
