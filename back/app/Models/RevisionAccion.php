<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevisionAccion extends Model
{
    protected $table = 'revisiones_accion';

    protected $guarded = [];

    protected $casts = [
        'fecha_hora' => 'datetime',
    ];

    public function accion(): BelongsTo
    {
        return $this->belongsTo(Accion::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
