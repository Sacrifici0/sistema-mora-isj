<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contacto extends Model
{
    use HasFactory;

    protected $table = 'contactos';

    protected $guarded = [];

    protected $casts = [
        'modificado_manualmente' => 'boolean',
        'principal' => 'boolean',
        'pertenece_a_tercero' => 'boolean',
        'fecha_obtencion' => 'date',
        'fecha_baja' => 'date',
    ];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    public function padron(): BelongsTo
    {
        return $this->belongsTo(Padron::class);
    }

    public function origenes(): HasMany
    {
        return $this->hasMany(ContactoInstitucional::class);
    }

    public static function telefonoValido(string $valor): bool
    {
        return preg_match('/^\+?[0-9\s().-]+$/D', $valor) && strlen(preg_replace('/\D/', '', $valor)) >= 3;
    }

    public static function normalizar(string $tipo, string $valor): string
    {
        return $tipo === 'Email' ? mb_strtolower(trim($valor)) : preg_replace('/[\s().-]+/', '', trim($valor));
    }
}
