<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;

class ConfiguracionMora extends Model
{
    protected $table = 'configuraciones_mora';

    protected $guarded = [];

    protected $casts = ['temprana_hasta' => 'integer', 'inicial_hasta' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (self $configuracion) {
            Validator::make($configuracion->getAttributes(), [
                'temprana_hasta' => ['required', 'integer', 'min:0', 'max:2147483645'],
                'inicial_hasta' => ['required', 'integer', 'gt:temprana_hasta', 'max:2147483646'],
            ], [
                '*.required' => 'Indicá el límite del segmento.',
                '*.integer' => 'El límite debe ser un número entero de días.',
                '*.min' => 'El límite no puede ser negativo.',
                '*.max' => 'El límite supera la cantidad de días admitida.',
                'inicial_hasta.gt' => 'El límite de mora inicial debe superar al de mora temprana.',
            ])->validate();
        });
    }

    public function claseDeudor(): BelongsTo
    {
        return $this->belongsTo(ClaseDeudor::class);
    }

    public function rangos(): array
    {
        return [
            ['nivel' => 1, 'nombre' => 'Temprana', 'dia_desde' => 0, 'dia_hasta' => $this->temprana_hasta],
            ['nivel' => 2, 'nombre' => 'Inicial', 'dia_desde' => $this->temprana_hasta + 1, 'dia_hasta' => $this->inicial_hasta],
            ['nivel' => 3, 'nombre' => 'Tardía', 'dia_desde' => $this->inicial_hasta + 1, 'dia_hasta' => null],
        ];
    }
}
