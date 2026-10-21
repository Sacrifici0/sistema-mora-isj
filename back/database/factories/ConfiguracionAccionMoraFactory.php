<?php

namespace Database\Factories;

use App\Models\ConfiguracionAccionMora;
use App\Models\RangoMora;
use App\Models\TipoAccion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConfiguracionAccionMora>
 */
class ConfiguracionAccionMoraFactory extends Factory
{
    protected $model = ConfiguracionAccionMora::class;

    public function definition(): array
    {
        return [
            'rango_mora_id' => RangoMora::factory(),
            'tipo_accion_id' => TipoAccion::factory(),
            'canal_id' => null,
            'habilitado' => true,
            'fecha_desde' => null,
            'fecha_hasta' => null,
        ];
    }
}
