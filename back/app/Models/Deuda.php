<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deuda extends Model
{
    use HasFactory;

    protected $table = 'deudas';

    protected $guarded = [];

    protected $hidden = ['evaluaciones_mora'];

    protected $casts = [
        'evaluaciones_mora' => 'array',
        'importe_total' => 'decimal:2',
        'importe_vencido' => 'decimal:2',
        'fecha_primera_vencida' => 'date:Y-m-d',
        'fecha_ultimo_vencimiento' => 'date:Y-m-d',
        'actualizado_institucional_en' => 'datetime',
    ];

    public function padron(): BelongsTo
    {
        return $this->belongsTo(Padron::class);
    }

    public function tributo(): BelongsTo
    {
        return $this->belongsTo(Tributo::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    public function claseDeudor(): BelongsTo
    {
        return $this->belongsTo(ClaseDeudor::class, 'clase_deudor_id');
    }

    public function rangoMora(): BelongsTo
    {
        return $this->belongsTo(RangoMora::class, 'rango_mora_id');
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }

    public function acciones(): HasMany
    {
        return $this->hasMany(Accion::class);
    }

    public function historialMora(): HasMany
    {
        return $this->hasMany(HistorialMora::class);
    }
}
