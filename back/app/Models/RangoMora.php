<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RangoMora extends Model
{
    use HasFactory;

    protected $table = 'rangos_mora';

    protected $guarded = [];

    protected $casts = [
        'activo' => 'boolean',
        'fecha_desde' => 'date',
        'fecha_hasta' => 'date',
    ];

    public function tributo(): BelongsTo
    {
        return $this->belongsTo(Tributo::class);
    }

    public function deudas(): HasMany
    {
        return $this->hasMany(Deuda::class, 'rango_mora_id');
    }

    public function historialMora(): HasMany
    {
        return $this->hasMany(HistorialMora::class);
    }

    public function configuraciones(): HasMany
    {
        return $this->hasMany(ConfiguracionAccionMora::class);
    }
}
