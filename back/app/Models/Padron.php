<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Padron extends Model
{
    use HasFactory;

    protected $table = 'padrones';

    protected $guarded = [];

    protected $casts = ['estado_campos_institucionales' => 'array'];

    public function contactos(): HasMany
    {
        return $this->hasMany(Contacto::class);
    }

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    public function deudas(): HasMany
    {
        return $this->hasMany(Deuda::class);
    }
}
