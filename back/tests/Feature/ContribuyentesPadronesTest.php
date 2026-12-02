<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Accion;
use App\Models\Padron;
use App\Models\Deuda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class ContribuyentesPadronesTest extends TestCase
{
    use RefreshDatabase;

    #[Group('PAG-01')]
    public function test_consulta_cobros_del_perfil_por_documento_desde_el_primer_vencimiento_incluyendo_hoy(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-23 16:00:00', 'America/Montevideo'));
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $persona = Contribuyente::factory()->create(['documento' => '00123456']);
        $fuente = \App\Models\Fuente::firstOrCreate(['nombre' => 'Geo Tributo']);
        $padron = Padron::factory()->for($persona)->create(['cm' => '123', 'fuente_id' => $fuente->id]);
        Deuda::factory()->create(['padron_id' => $padron->id, 'fecha_primera_vencida' => '2026-06-03']);
        config(['services.institucional.base_url' => 'https://institucional.test', 'services.institucional.usuario' => 'test', 'services.institucional.password' => 'test']);
        Http::fake(fn () => Http::response([
            'data' => [['CM' => 123, 'DOCUMENTO' => '00123456', 'NUMERO_COBRO' => 1234, 'FECHA_COBRO' => '2026-11-23', 'IMPORTE_TOTAL' => '12.30']],
            'meta' => ['total' => 1, 'current_page' => 1, 'per_page' => 100, 'last_page' => 1, 'has_more' => false],
        ]));
        $this->getJson("/api/contribuyentes/{$persona->id}/consulta-cobros")->assertOk()->assertJsonPath("padrones.{$padron->id}.0.importe_informado", '12.30');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/facturas/canceladas?') && $r['documento'] === '00123456' && $r['fecha_desde'] === '2026-06-03' && $r['fecha_hasta'] === '2026-11-24');
        $persona->update(['documento' => null]);
        $this->getJson("/api/contribuyentes/{$persona->id}/consulta-cobros")->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_periodo_de_cobros_elegido_sin_primer_vencimiento(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-23 16:00:00', 'America/Montevideo'));
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $persona = Contribuyente::factory()->create(['documento' => '00123456']);
        $fuente = \App\Models\Fuente::firstOrCreate(['nombre' => 'Geo Tributo']);
        Padron::factory()->for($persona)->create(['cm' => '123', 'fuente_id' => $fuente->id]);
        $ruta = "/api/contribuyentes/{$persona->id}/consulta-cobros";
        config(['services.institucional.base_url' => 'https://institucional.test', 'services.institucional.usuario' => 'test', 'services.institucional.password' => 'test']);
        Http::fake(fn () => Http::response(['data' => [], 'meta' => ['total' => 0, 'current_page' => 1, 'per_page' => 100, 'last_page' => 1, 'has_more' => false]]));
        foreach (['desde=2026-10-31', 'desde=2026-11-01&hasta=2026-10-31', 'desde=2026-11-23&hasta=2026-11-24'] as $invalido) {
            $this->getJson($ruta.'?'.$invalido)->assertUnprocessable();
        }
        Http::assertNothingSent();
        $this->getJson($ruta.'?desde=2026-10-31&hasta=2026-10-31')->assertOk()->assertJsonPath('desde', '2026-10-31')->assertJsonPath('hasta', '2026-10-31');
        Http::assertSent(fn ($r) => $r['fecha_desde'] === '2026-10-31' && $r['fecha_hasta'] === '2026-11-01');
    }

    public function test_las_consultas_de_pendientes_usan_el_documento_del_perfil(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $persona = Contribuyente::factory()->create(['documento' => '00123456']);
        $this->getJson("/api/contribuyentes/{$persona->id}/pendientes/facturas")->assertOk()->assertJsonPath('sin_origen', true)->assertJsonCount(0, 'data');
        foreach (['Geo Tributo', 'SUCIVE', 'SUCIVE'] as $nombre) {
            $padron = Padron::factory()->for($persona)->create();
            Deuda::factory()->create(['padron_id' => $padron->id, 'fuente_id' => \App\Models\Fuente::firstOrCreate(['nombre' => $nombre])->id]);
        }
        config(['services.institucional.base_url' => 'https://institucional.test', 'services.institucional.usuario' => 'test', 'services.institucional.password' => 'test']);
        Http::fake(fn () => Http::response([
            'data' => [['DOCUMENTO' => '00123456', 'NUMERO_PADRON' => 12, 'NUMERO_CONVENIO' => 34, 'IMPORTE_DEUDA' => '45.60']],
            'meta' => ['total' => 1, 'current_page' => 1, 'per_page' => 100, 'last_page' => 1, 'has_more' => false],
        ]));
        foreach (['facturas' => 'NUMERO_PADRON', 'convenios' => 'NUMERO_CONVENIO'] as $tipo => $campo) {
            $this->getJson("/api/contribuyentes/{$persona->id}/pendientes/{$tipo}?documento=otro")->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment(['origen' => 'SUCIVE'])->assertJsonFragment(['origen' => 'Geo Tributo'])
                ->assertJsonPath('data.0.'.$campo, $tipo === 'facturas' ? '12' : '34')->assertJsonMissingPath('data.0.DOCUMENTO');
            foreach (['', 'sucive/'] as $prefijo) {
                Http::assertSent(fn ($peticion) => str_contains($peticion->url(), "/utec/{$prefijo}{$tipo}/pendientes?") && $peticion['documento'] === '00123456');
            }
        }
        $persona->update(['documento' => null]);
        $this->getJson("/api/contribuyentes/{$persona->id}/pendientes/facturas")->assertUnprocessable();
        Http::assertSentCount(4);
    }

    public function test_filtra_padrones_por_gestiones_en_cualquiera_de_sus_deudas(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $conGestion = Padron::factory()->create(['cm' => '4822001']);
        $sinGestion = Padron::factory()->create(['cm' => '4822002']);
        Deuda::factory()->for($sinGestion)->create();
        Deuda::factory()->for($conGestion)->create();
        $gestionada = Deuda::factory()->for($conGestion)->create([
            'fuente_id' => \App\Models\Fuente::firstOrCreate(['nombre' => 'SUCIVE'])->id,
        ]);
        Accion::factory()->for($gestionada)->count(2)->create();

        $this->getJson('/api/padrones?con_gestion=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $conGestion->id);
        $this->getJson('/api/padrones?con_gestion=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sinGestion->id);
        $this->getJson('/api/padrones?con_gestion=1&q=4822002')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/padrones?q=4822')->assertOk()->assertJsonCount(2, 'data');
    }

    private function cargarDatos(): void
    {
        $molinos = Contribuyente::factory()->create([
            'nombre' => 'Molinos del Sur',
            'codigo_contribuyente' => '100001',
            'estado' => 'activo',
        ]);

        $panaderia = Contribuyente::factory()->create([
            'nombre' => 'Panaderia Central',
            'codigo_contribuyente' => '100002',
            'estado' => 'activo',
        ]);

        $padronUrbano = Padron::factory()
            ->for($molinos)
            ->create([
                'cm' => '48-000001',
                'pad_tipo' => 'URBANO',
            ]);

        Padron::factory()
            ->for($panaderia)
            ->create([
                'cm' => '48-000002',
                'pad_tipo' => 'RURAL',
            ]);

        Deuda::factory()->create([
            'padron_id' => $padronUrbano->id,
        ]);
    }

    public function test_los_endpoints_exigen_autenticacion(): void
    {
        $this->getJson('/api/contribuyentes')->assertUnauthorized();
        $this->getJson('/api/contribuyentes/1')->assertUnauthorized();
        $this->getJson('/api/padrones')->assertUnauthorized();
        $this->getJson('/api/padrones/1')->assertUnauthorized();
    }

    
#[Group('AUTH-03')]
public function test_los_endpoints_exigen_permiso_ver_cartera(): void
{
    $contribuyente = Contribuyente::factory()->create();

    $padron = Padron::factory()
        ->for($contribuyente)
        ->create();

    $this->actingAs($this->usuarioCon('registrar_acciones'));

    $this->getJson('/api/contribuyentes')
        ->assertForbidden();

    $this->getJson("/api/contribuyentes/{$contribuyente->id}")
        ->assertForbidden();

    $this->getJson('/api/padrones')
        ->assertForbidden();

    $this->getJson("/api/padrones/{$padron->id}")
        ->assertForbidden();
}


    #[Group('CAR-03')]
    public function test_lista_y_busca_contribuyentes(): void
    {
        $this->cargarDatos();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/contribuyentes')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/contribuyentes?q=molinos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Molinos del Sur')
            ->assertJsonPath('data.0.cantidad_padrones', 1);
    }

    public function test_detalle_de_contribuyente_incluye_padrones(): void
    {
        $this->cargarDatos();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $contribuyente = Contribuyente::where(
            'codigo_contribuyente',
            '100001'
        )->firstOrFail();

        $this->getJson("/api/contribuyentes/{$contribuyente->id}")
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Molinos del Sur')
            ->assertJsonCount(1, 'data.padrones')
            ->assertJsonPath('data.padrones.0.cm', '48-000001');
    }

    #[Group('CAR-03')]
    public function test_lista_y_filtra_padrones(): void
    {
        $this->cargarDatos();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/padrones')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/padrones?pad_tipo=URBANO')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cm', '48-000001')
            ->assertJsonPath('data.0.cantidad_deudas', 1);

        $this->getJson('/api/padrones?q=panaderia')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cm', '48-000002');
    }

    #[Group('CAR-05')]
    public function test_detalle_de_padron_incluye_deudas(): void
    {
        $this->cargarDatos();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $padron = Padron::where('cm', '48-000001')->firstOrFail();

        $this->getJson("/api/padrones/{$padron->id}")
            ->assertOk()
            ->assertJsonPath('data.cm', '48-000001')
            ->assertJsonPath(
                'data.contribuyente.nombre',
                'Molinos del Sur'
            )
            ->assertJsonCount(1, 'data.deudas');
    }

    public function test_valida_los_filtros(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/contribuyentes?per_page=200')
            ->assertUnprocessable();

        $this->getJson('/api/padrones?per_page=0')
            ->assertUnprocessable();
    }

    public function test_devuelve_404_para_registros_inexistentes(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/contribuyentes/999999')
            ->assertNotFound();

        $this->getJson('/api/padrones/999999')
            ->assertNotFound();
    }

    
    public function test_paginacion_de_contribuyentes(): void
    {
        Contribuyente::factory()->count(15)->create();

        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/contribuyentes?per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_filtra_padrones_por_contribuyente(): void
    {
        $contribuyente1 = Contribuyente::factory()->create();
        $contribuyente2 = Contribuyente::factory()->create();

        Padron::factory()->for($contribuyente1)->count(2)->create();
        Padron::factory()->for($contribuyente2)->create();

        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson(
            "/api/padrones?contribuyente_id={$contribuyente1->id}"
        )
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);
    }

}
