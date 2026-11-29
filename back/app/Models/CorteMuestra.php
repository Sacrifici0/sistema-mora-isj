<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorteMuestra extends Model
{
    public const AUTOMATICO = 'automatico';

    public const MANUAL = 'manual';

    protected $table = 'cortes_muestra';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'fecha_corte' => 'date:Y-m-d',
        'fecha_programada' => 'date:Y-m-d',
        'generado_en' => 'datetime',
        'importaciones' => 'array',
        'sincronizacion_en_curso' => 'boolean',
    ];

    public function muestra(): BelongsTo
    {
        return $this->belongsTo(
            Muestra::class,
            'muestra_id'
        );
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'usuario_id'
        );
    }
}