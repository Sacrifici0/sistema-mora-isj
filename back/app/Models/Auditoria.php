<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Auditoria extends Model
{
    protected $table = 'auditorias';

    // Append-only (GM-36): la tabla no tiene updated_at y un trigger rechaza UPDATE y DELETE.
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'fecha_hora' => 'datetime',
        'valores_antes' => 'array',
        'valores_despues' => 'array',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
