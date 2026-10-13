<?php

namespace Database\Factories;

use App\Models\Contacto;
use App\Models\Contribuyente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contacto>
 */
class ContactoFactory extends Factory
{
    protected $model = Contacto::class;

    public function definition(): array
    {
        return [
            'contribuyente_id' => Contribuyente::factory(),
            'fuente_id' => null,
            'tipo' => 'Email',
            'valor' => fake()->safeEmail(),
            'principal' => false,
            'estado' => 'activo',
            'pertenece_a_tercero' => false,
            'titular_descripcion' => null,
            'fecha_obtencion' => null,
            'fecha_baja' => null,
            'motivo_baja' => null,
        ];
    }

    public function principal(): static
    {
        return $this->state(fn (array $attributes) => [
            'principal' => true,
        ]);
    }

    public function telefono(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo' => 'SMS',
            'valor' => fake()->numerify('09#######'),
        ]);
    }

    public function dadoDeBaja(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'inactivo',
            'fecha_baja' => now()->toDateString(),
            'motivo_baja' => 'Numero inexistente',
        ]);
    }
}
