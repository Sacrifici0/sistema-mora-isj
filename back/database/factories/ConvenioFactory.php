<?php

namespace Database\Factories;

use App\Models\Contribuyente;
use App\Models\Convenio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Convenio>
 */
class ConvenioFactory extends Factory
{
    protected $model = Convenio::class;

    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('CV-####'),
            'contribuyente_id' => Contribuyente::factory(),
            'estado' => 'vigente',
            'fecha_inicio' => now()->subMonths(3)->toDateString(),
            'fecha_fin' => null,
            'fecha_incumplimiento' => null,
            'observacion' => null,
        ];
    }

    public function incumplido(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'incumplido',
            'fecha_incumplimiento' => now()->subDays(10)->toDateString(),
        ]);
    }
}
