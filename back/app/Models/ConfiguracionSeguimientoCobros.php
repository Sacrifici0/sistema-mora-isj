<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracionSeguimientoCobros extends Model
{
    protected $table = 'configuraciones_seguimiento_cobros';

    protected $fillable = [
        'cantidad',
        'unidad',
        'version',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'version' => 'integer',
    ];
}