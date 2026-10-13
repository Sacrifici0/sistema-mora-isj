<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClaseDeudor extends Model
{
    use HasFactory;

    protected $table = 'clases_deudor';

    protected $guarded = [];

    public function tributo(): BelongsTo
    {
        return $this->belongsTo(Tributo::class);
    }

    public function deudas(): HasMany
    {
        return $this->hasMany(Deuda::class);
    }
}
