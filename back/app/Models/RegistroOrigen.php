<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto vigente de un registro de la API institucional (GM-45). Sin el cuerpo del registro (INT-07). */
class RegistroOrigen extends Model
{
    protected $table = 'registros_origen';

    protected $guarded = [];

    protected $casts = [
        'visto_en' => 'datetime',
        'ausente_desde' => 'datetime',
    ];

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }
}
