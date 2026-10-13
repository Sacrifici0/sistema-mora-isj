<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tributo extends Model
{
    use HasFactory;

    protected $table = 'tributos';

    protected $guarded = [];

    public function deudas(): HasMany
    {
        return $this->hasMany(Deuda::class);
    }

    public function rangosMora(): HasMany
    {
        return $this->hasMany(RangoMora::class);
    }

    public function clasesDeudor(): HasMany
    {
        return $this->hasMany(ClaseDeudor::class);
    }
}
