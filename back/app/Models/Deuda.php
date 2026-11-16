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
        'ultima_presencia_en' => 'datetime',
        'ausencia_detectada_en' => 'datetime',
        'estado_campos_institucionales' => 'array',
        'deuda_facturas' => 'decimal:2',
        'saldo_a_favor' => 'decimal:2',
        'credito_descontado' => 'decimal:2',
        'cant_fact_venc' => 'integer',
        'cant_fact_con_deuda' => 'integer',
        'anio_desde' => 'integer',
        'anio_hasta' => 'integer',
        'cant_anios_deuda' => 'integer',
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

    public function revisionesPendientes(): HasMany
    {
        return $this->hasMany(RevisionPendiente::class);
    }
}
