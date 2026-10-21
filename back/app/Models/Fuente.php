<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fuente extends Model
{
    use HasFactory;

    protected $table = 'fuentes';

    protected $guarded = [];

    public function padrones(): HasMany
    {
        return $this->hasMany(Padron::class);
    }

    public function deudas(): HasMany
    {
        return $this->hasMany(Deuda::class);
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(Contacto::class);
    }

    public function sincronizaciones(): HasMany
    {
        return $this->hasMany(Sincronizacion::class);
    }
}
