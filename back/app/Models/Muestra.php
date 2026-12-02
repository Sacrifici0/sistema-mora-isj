<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Muestra extends Model
{
    public const GENERACION_PENDIENTE = 'pendiente';

    public const GENERACION_PROCESANDO = 'procesando';

    public const GENERACION_COMPLETADA = 'completada';

    public const GENERACION_FALLIDA = 'fallida';

    protected $table = 'muestras';

    protected $guarded = [];

    protected $casts = [
        'criterio' => 'array',
        'periodicidad_meses' => 'integer',
        'capturada_en' => 'datetime',
        'generacion_iniciada_en' => 'datetime',
        'generacion_finalizada_en' => 'datetime',
        'corte_solicitado_en' => 'datetime',
    ];

    public function generacionCompletada(): bool
    {
        return $this->estado_generacion
            === self::GENERACION_COMPLETADA;
    }

    public function generacionCorteEnCurso(): bool
    {
        return in_array(
            $this->estado_generacion_corte,
            [
                self::GENERACION_PENDIENTE,
                self::GENERACION_PROCESANDO,
            ],
            true
        );
    }

    public function padrones(): BelongsToMany
    {
        return $this->belongsToMany(
            Padron::class,
            'muestra_padron',
            'muestra_id',
            'padron_id'
        );
    }

    public function cortes(): HasMany
    {
        return $this->hasMany(
            CorteMuestra::class,
            'muestra_id'
        );
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'creada_por'
        );
    }
}