<?php

namespace Database\Seeders;

use App\Models\Accion;
use App\Models\Contacto;
use App\Models\Contribuyente;
use App\Models\Convenio;
use App\Models\Deuda;
use App\Models\Factura;
use App\Models\Fuente;
use App\Models\Padron;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use App\Models\Tributo;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos sintéticos para E2E y rendimiento (Plan de Testing §7). Usa factories,
 * así que solo funciona con las dependencias de desarrollo: nunca en producción.
 * SEED_DEUDAS define cuántas deudas aleatorias se suman a los escenarios fijos.
 */
class DatosPruebaSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        if (Padron::where('cm', 'E2E-0001')->exists()) {
            return;
        }

        $tributos = Tributo::all();
        $fuentes = Fuente::whereIn('nombre', Fuente::INSTITUCIONALES)->get();
        $rangos = RangoMora::whereNull('tributo_id')->orderBy('nivel')->get();
        $rangoPara = fn (int $dias) => $rangos->first(fn ($r) => $dias >= $r->dia_desde && ($r->dia_hasta === null || $dias <= $r->dia_hasta));

        $deuda = function (Padron $padron, int $dias, float $importe) use ($tributos, $fuentes, $rangoPara): Deuda {
            $deuda = Deuda::factory()->vencida($dias, $importe)->create([
                'padron_id' => $padron->id,
                'tributo_id' => $tributos->random()->id,
                'fuente_id' => $fuentes->random()->id,
                'rango_mora_id' => $rangoPara($dias)->id,
            ]);
            Factura::factory()->count(random_int(1, 3))->create(['deuda_id' => $deuda->id]);

            return $deuda;
        };

        // Escenario fijo que buscan los E2E: tres segmentos, contacto, convenio y gestiones previas.
        $e2e = Contribuyente::factory()->create(['nombre' => 'Contribuyente E2E']);
        Contacto::factory()->principal()->create(['contribuyente_id' => $e2e->id]);
        Convenio::factory()->create(['contribuyente_id' => $e2e->id]);
        // Una deuda por padrón y fuente: cada segmento va en su propio padrón.
        $tardia = null;
        foreach (['E2E-0001' => 400, 'E2E-0002' => 120, 'E2E-0003' => 30] as $cm => $dias) {
            $creada = $deuda(Padron::factory()->create(['cm' => $cm, 'contribuyente_id' => $e2e->id]), $dias, 1000 * $dias);
            $tardia ??= $creada;
        }
        $tipo = TipoAccion::where('estado', 'activo')->firstOrFail();
        $analista = User::where('email', 'martin.cabrera@imsj.gub.uy')->first();
        foreach ([20, 10] as $hace) {
            Accion::factory()->create([
                'deuda_id' => $tardia->id, 'tipo_accion_id' => $tipo->id, 'user_id' => $analista?->id,
                'fecha_hora' => now()->subDays($hace), 'descripcion' => "Gestión histórica de hace {$hace} días",
            ]);
        }

        $sinContacto = Contribuyente::factory()->create(['nombre' => 'Contribuyente sin contacto']);
        $deuda(Padron::factory()->create(['cm' => 'E2E-0004', 'contribuyente_id' => $sinContacto->id]), 200, 15000);

        $cantidad = (int) env('SEED_DEUDAS', 60);
        for ($i = 0; $i < $cantidad; $i++) {
            // Sin factory: su código único (C-####) se agota en 10.000 contribuyentes.
            $contribuyente = Contribuyente::create(['codigo_contribuyente' => sprintf('P-%07d', $i), 'nombre' => fake()->company(),
                'tipo_persona' => 'JURIDICA', 'documento' => fake()->numerify('########'), 'estado' => 'activo']);
            $deuda(Padron::factory()->create(['contribuyente_id' => $contribuyente->id]), random_int(1, 1500), random_int(500, 500000));
        }
    }
}
