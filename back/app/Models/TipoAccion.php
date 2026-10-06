<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipoAccion extends Model
{
    protected $table = 'tipos_accion';

    protected $guarded = [];

    public function acciones(): HasMany
    {
        return $this->hasMany(Accion::class);
    }

    public function configuraciones(): HasMany
    {
        return $this->hasMany(ConfiguracionAccionMora::class);
    }
}
