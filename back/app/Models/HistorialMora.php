<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialMora extends Model
{
    protected $table = 'historial_mora';

    protected $guarded = [];

    protected $casts = [
        'fecha_desde' => 'datetime',
        'fecha_hasta' => 'datetime',
    ];

    public function deuda(): BelongsTo
    {
        return $this->belongsTo(Deuda::class);
    }

    public function rangoMora(): BelongsTo
    {
        return $this->belongsTo(RangoMora::class, 'rango_mora_id');
    }
}
