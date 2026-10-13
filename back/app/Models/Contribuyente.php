<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contribuyente extends Model
{
    use HasFactory;

    protected $table = 'contribuyentes';

    protected $guarded = [];

    public function padrones(): HasMany
    {
        return $this->hasMany(Padron::class);
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(Contacto::class);
    }

    public function convenios(): HasMany
    {
        return $this->hasMany(Convenio::class);
    }
}
