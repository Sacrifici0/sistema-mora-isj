<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Canal extends Model
{
    use HasFactory;

    protected $table = 'canales';

    protected $guarded = [];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function acciones(): HasMany
    {
        return $this->hasMany(Accion::class);
    }

    public function configuraciones(): HasMany
    {
        return $this->hasMany(ConfiguracionAccionMora::class);
    }
}
