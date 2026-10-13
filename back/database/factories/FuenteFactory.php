<?php

namespace Database\Factories;

use App\Models\Fuente;
use Illuminate\Database\Eloquent\Factories\Factory;

class FuenteFactory extends Factory
{
    protected $model = Fuente::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->company(),
            'tipo' => 'externa',
            'descripcion' => null,
            'estado' => 'activo',
        ];
    }

    public function interna(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo' => 'interna',
        ]);
    }
}
