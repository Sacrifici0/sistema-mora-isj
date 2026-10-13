<?php

namespace Database\Factories;

use App\Models\ClaseDeudor;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClaseDeudorFactory extends Factory
{
    protected $model = ClaseDeudor::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->word(),
            'pad_tipo' => 'URBANO',
            'tributo_id' => null,
            'descripcion' => null,
            'estado' => 'activo',
        ];
    }
}
