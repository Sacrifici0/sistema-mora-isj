<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactoInstitucional extends Model
{
    protected $table = 'contactos_institucionales';

    protected $guarded = [];

    public $timestamps = false;

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Contacto::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    public function padron(): BelongsTo
    {
        return $this->belongsTo(Padron::class);
    }
}
