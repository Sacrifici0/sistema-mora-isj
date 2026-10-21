<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfiguracionAccionMora extends Model
{
    use HasFactory;

    protected $table = 'configuracion_accion_mora';

    protected $guarded = [];

    protected $casts = [
        'habilitado' => 'boolean',
        'fecha_desde' => 'date',
        'fecha_hasta' => 'date',
    ];

    public function rangoMora(): BelongsTo
    {
        return $this->belongsTo(RangoMora::class, 'rango_mora_id');
    }

    public function tipoAccion(): BelongsTo
    {
        return $this->belongsTo(TipoAccion::class, 'tipo_accion_id');
    }

    public function canal(): BelongsTo
    {
        return $this->belongsTo(Canal::class, 'canal_id');
    }
}
