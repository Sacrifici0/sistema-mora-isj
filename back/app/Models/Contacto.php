<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Contacto extends Model
{
    protected $table = 'contactos';

    protected $guarded = [];

    protected $casts = [
        'principal' => 'boolean',
        'pertenece_a_tercero' => 'boolean',
        'fecha_obtencion' => 'date',
        'fecha_baja' => 'date',
    ];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }
}
