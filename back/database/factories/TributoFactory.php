<?php

namespace Database\Factories;

use App\Models\Tributo;
use Illuminate\Database\Eloquent\Factories\Factory;

class TributoFactory extends Factory
{
    protected $model = Tributo::class;

    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('T-###'),
            'nombre' => fake()->words(2, true),
            'descripcion' => null,
            'estado' => 'activo',
        ];
    }
}
