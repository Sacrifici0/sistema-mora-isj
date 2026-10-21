<?php

namespace Database\Factories;

use App\Models\TipoAccion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TipoAccion>
 */
class TipoAccionFactory extends Factory
{
    protected $model = TipoAccion::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->words(3, true),
            'descripcion' => null,
            'medio_asociado' => null,
            'estado' => 'activo',
        ];
    }

    public function intimacion(): static
    {
        return $this->state(fn (array $attributes) => [
            'nombre' => 'Intimación formal',
        ]);
    }
}
