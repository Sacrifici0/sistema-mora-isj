<?php

namespace Database\Factories;

use App\Models\Contribuyente;
use Illuminate\Database\Eloquent\Factories\Factory;

class ContribuyenteFactory extends Factory
{
    protected $model = Contribuyente::class;

    public function definition(): array
    {
        return [
            'codigo_contribuyente' => fake()->unique()->bothify('C-####'),
            'nombre' => fake()->company(),
            'tipo_persona' => 'JURIDICA',
            'documento' => fake()->numerify('########'),
            'estado' => 'activo',
        ];
    }

    public function persona(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_persona' => 'FISICA',
            'nombre' => fake()->name(),
        ]);
    }
}
