<?php

namespace Database\Factories;

use App\Models\Deuda;
use App\Models\Factura;
use Illuminate\Database\Eloquent\Factories\Factory;

class FacturaFactory extends Factory
{
    protected $model = Factura::class;

    public function definition(): array
    {
        return [
            'deuda_id' => Deuda::factory(),
            'numero_factura' => fake()->unique()->numerify('F-######'),
            'fecha_emision' => now()->subMonths(7)->toDateString(),
            'fecha_vencimiento' => now()->subMonths(6)->toDateString(),
            'importe' => 10000,
            'saldo' => 10000,
            'estado' => 'PENDIENTE',
            'posicion_secuencia' => null,
            'fecha_pago' => null,
        ];
    }

    public function pagada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'PAGADA',
            'saldo' => 0,
            'fecha_pago' => now()->toDateString(),
        ]);
    }

    public function vencida(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'VENCIDA',
        ]);
    }
}
