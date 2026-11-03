<?php

namespace Database\Factories;

use App\Models\Deuda;
use App\Models\Padron;
use App\Models\RangoMora;
use App\Models\Tributo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

class DeudaFactory extends Factory
{
    protected $model = Deuda::class;

    public function definition(): array
    {
        return [
            'padron_id' => Padron::factory(),
            'tributo_id' => Tributo::factory(),
            'fuente_id' => null,
            'clase_deudor_id' => null,
            'estado' => 'vigente',
            'importe_total' => 0,
            'importe_vencido' => 0,
            'fecha_primera_vencida' => null,
            'dias_mora' => 0,
        ];
    }

    public function vencida(int $diasMora = 120, float $importe = 50000): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'vencida',
            'dias_mora' => $diasMora,
            'importe_vencido' => $importe,
            'importe_total' => $importe,
            'fecha_primera_vencida' => Carbon::now('America/Montevideo')->subDays($diasMora)->toDateString(),
        ]);
    }

    public function enRango(RangoMora $rango): static
    {
        return $this->state(fn (array $attributes) => [
            'rango_mora_id' => $rango->id,
        ]);
    }
}
