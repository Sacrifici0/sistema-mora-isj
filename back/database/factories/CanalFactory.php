<?php

namespace Database\Factories;

use App\Models\Canal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Canal>
 */
class CanalFactory extends Factory
{
    protected $model = Canal::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->randomElement(['SMS', 'WhatsApp', 'Email', 'Carta', 'Llamada']),
            'descripcion' => null,
            'activo' => true,
        ];
    }

    public function email(): static
    {
        return $this->state(fn (array $attributes) => [
            'nombre' => 'Email',
        ]);
    }
}
