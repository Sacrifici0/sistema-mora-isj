<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Padron;
use App\Models\Deuda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContribuyentesPadronesTest extends TestCase
{
    use RefreshDatabase;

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
