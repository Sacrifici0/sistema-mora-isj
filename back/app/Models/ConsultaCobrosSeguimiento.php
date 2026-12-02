<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultaCobrosSeguimiento extends Model
{
    protected $table = 'consultas_cobros_seguimiento';

    public const PENDIENTE = 'pendiente';

    public const PROCESANDO = 'procesando';

    public const COMPLETADA = 'completada';

    public const FALLIDA = 'fallida';
    public const VERSION_CRITERIO_TEMPORAL = 3;

    protected $guarded = [];

   protected function casts(): array
{
    return [
        'fecha_desde' => 'date:Y-m-d',
        'fecha_hasta' => 'date:Y-m-d',
        'solicitada_en' => 'datetime',
        'iniciada_en' => 'datetime',
        'finalizada_en' => 'datetime',
        'periodos_institucionales' => 'array',
        'version_criterio_temporal' => 'integer',
    ];
}

    public function corteDesde(): BelongsTo
    {
        return $this->belongsTo(
            CorteMuestra::class,
            'corte_desde_id'
        );
    }

    public function corteHasta(): BelongsTo
    {
        return $this->belongsTo(
            CorteMuestra::class,
            'corte_hasta_id'
        );
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'usuario_id'
        );
    }

    public function completada(): bool
    {
        return $this->estado === self::COMPLETADA;
    }
}