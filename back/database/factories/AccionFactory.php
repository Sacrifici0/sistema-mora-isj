<?php

namespace Database\Factories;

use App\Models\Accion;
use App\Models\Deuda;
use App\Models\TipoAccion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Accion>
 */
class AccionFactory extends Factory
{
    protected $model = Accion::class;

    public function definition(): array
    {
        return [
            'deuda_id' => Deuda::factory(),
            'tipo_accion_id' => TipoAccion::factory(),
            'canal_id' => null,
            'user_id' => null,
            'contacto_id' => null,
            'fecha_hora' => now()->subDays(5),
            'resultado' => null,
            'hubo_respuesta' => false,
            'descripcion' => null,
            'estado' => 'REGISTRADA',
        ];
    }

    public function conRespuesta(): static
    {
        return $this->state(fn (array $attributes) => [
            'hubo_respuesta' => true,
            'resultado' => 'CONTACTADO',
        ]);
    }

    public function enFecha(string $fecha): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_hora' => $fecha,
        ]);
    }
}
