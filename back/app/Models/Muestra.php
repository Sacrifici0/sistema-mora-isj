<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Muestra extends Model
{
    protected $table = 'muestras';

    protected $guarded = [];

    protected $casts = [
        'criterio' => 'array',
        'periodicidad_meses' => 'integer',
    ];

    public function padrones(): BelongsToMany
    {
        return $this->belongsToMany(Padron::class, 'muestra_padron', 'muestra_id', 'padron_id');
    }

    public function cortes(): HasMany
    {
        return $this->hasMany(CorteMuestra::class, 'muestra_id');
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }
}
