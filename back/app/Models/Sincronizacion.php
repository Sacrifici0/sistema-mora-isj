<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sincronizacion extends Model
{
    public const EN_CURSO = 'en_curso';

    public const OK = 'ok';

    public const PARCIAL = 'parcial';

    public const ERROR = 'error';

    public const INTERRUMPIDA = 'interrumpida';

    public const PRUEBA = 'prueba';

    public const COMPLETA = 'completa';

    public const MANUAL = 'manual';

    public const AUTOMATICO = 'automatico';

    protected $table = 'sincronizaciones';

    protected $guarded = [];

    protected $casts = [
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
    ];

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function errores(): HasMany
    {
        return $this->hasMany(ErrorSincronizacion::class);
    }
}
