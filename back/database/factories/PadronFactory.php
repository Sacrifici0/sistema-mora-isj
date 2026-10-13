<?php

namespace Database\Factories;

use App\Models\Contribuyente;
use App\Models\Padron;
use Illuminate\Database\Eloquent\Factories\Factory;

class PadronFactory extends Factory
{
    protected $model = Padron::class;

    public function definition(): array
    {
        return [
            'cm' => fake()->unique()->numerify('48-######'),
            'contribuyente_id' => Contribuyente::factory(),
            'pad_tipo' => 'URBANO',
            'estado' => 'activo',
        ];
    }

    public function rural(): static
    {
        return $this->state(fn (array $attributes) => [
            'pad_tipo' => 'RURAL',
        ]);
    }
}
