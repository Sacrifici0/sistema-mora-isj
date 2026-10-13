<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Accion extends Model
{
    use HasFactory;

    protected $table = 'acciones';

    protected $guarded = [];

    protected $casts = [
        'fecha_hora' => 'datetime',
        'hubo_respuesta' => 'boolean',
    ];

    public function deuda(): BelongsTo
    {
        return $this->belongsTo(Deuda::class);
    }

    public function tipoAccion(): BelongsTo
    {
        return $this->belongsTo(TipoAccion::class, 'tipo_accion_id');
    }

    public function canal(): BelongsTo
    {
        return $this->belongsTo(Canal::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Contacto::class);
    }

    public function revisiones(): HasMany
    {
        return $this->hasMany(RevisionAccion::class);
    }
}
