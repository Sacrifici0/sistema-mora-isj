<?php

namespace Database\Factories;

use App\Models\RangoMora;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RangoMora>
 */
class RangoMoraFactory extends Factory
{
    protected $model = RangoMora::class;

    public function definition(): array
    {
        return [
            'tributo_id' => null,
            'nombre' => 'Temprana',
            'dia_desde' => 0,
            'dia_hasta' => 90,
            'nivel' => 1,
            'observacion' => null,
            'activo' => true,
            'version' => 1,
            'fecha_desde' => null,
            'fecha_hasta' => null,
        ];
    }

    public function temprana(): static
    {
        return $this->state(fn (array $attributes) => [
            'nombre' => 'Temprana',
            'dia_desde' => 0,
            'dia_hasta' => 90,
            'nivel' => 1,
        ]);
    }

    public function inicial(): static
    {
        return $this->state(fn (array $attributes) => [
            'nombre' => 'Inicial',
            'dia_desde' => 91,
            'dia_hasta' => 365,
            'nivel' => 2,
        ]);
    }

    public function tardia(): static
    {
        return $this->state(fn (array $attributes) => [
            'nombre' => 'Tardía',
            'dia_desde' => 366,
            'dia_hasta' => null,
            'nivel' => 3,
        ]);
    }
}
