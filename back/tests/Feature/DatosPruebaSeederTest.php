<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\Contribuyente;
use App\Models\Convenio;
use App\Models\Deuda;
use App\Models\Padron;
use Database\Seeders\DatosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatosPruebaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_siembra_escenarios_representativos(): void
    {
        $this->seed(DatosPruebaSeeder::class);

        $padron = Padron::where('cm', 'E2E-0001')->firstOrFail();
        $this->assertSame('Contribuyente E2E', $padron->contribuyente->nombre);
        $deudasE2e = Deuda::whereHas('padron', fn ($q) => $q->where('contribuyente_id', $padron->contribuyente_id));
        $this->assertSame([30, 120, 400], $deudasE2e->clone()->orderBy('dias_mora')->pluck('dias_mora')->all());
        $this->assertTrue($deudasE2e->clone()->whereDoesntHave('facturas')->doesntExist());
        $this->assertGreaterThan(0, $padron->contribuyente->contactos()->count());
        $this->assertSame(1, Convenio::where('contribuyente_id', $padron->contribuyente_id)->count());
        $this->assertSame(2, Accion::whereIn('deuda_id', $padron->deudas()->pluck('id'))->count());
        $this->assertTrue(Contribuyente::whereDoesntHave('contactos')->exists());
        $this->assertSame(64, Deuda::count());
    }

    public function test_correrlo_dos_veces_no_duplica(): void
    {
        $this->seed(DatosPruebaSeeder::class);
        $this->seed(DatosPruebaSeeder::class);

        $this->assertSame(64, Deuda::count());
    }
}
