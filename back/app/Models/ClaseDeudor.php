<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class ClaseDeudor extends Model
{
    use HasFactory;

    protected $table = 'clases_deudor';

    protected $guarded = [];

    protected $casts = ['codigos' => 'array'];

    protected static function booted(): void
    {
        static::saving(function (self $clase) {
            if ($clase->modo_codigos === null && $clase->codigos === null) {
                return; // Compatibilidad con clases heredadas sin regla.
            }
            if (! in_array($clase->modo_codigos, ['incluye', 'excluye'], true)
                || ! is_array($clase->codigos) || $clase->codigos === []
                || trim($clase->pad_tipo ?? '') === '') {
                throw ValidationException::withMessages(['codigos' => 'Indicá PADTIPO, una regla de inclusión o exclusión y al menos un código.']);
            }
            $codigos = [];
            foreach ($clase->codigos as $codigo) {
                if ((! is_string($codigo) && ! is_int($codigo)) || ! preg_match('/^[0-9]+$/D', trim((string) $codigo))) {
                    throw ValidationException::withMessages(['codigos' => 'Los códigos deben contener únicamente dígitos.']);
                }
                $codigos[] = ltrim(trim((string) $codigo), '0') ?: '0';
            }
            $codigos = array_values(array_unique($codigos));
            sort($codigos, SORT_STRING);
            $clase->codigos = $codigos;
            $clase->pad_tipo = mb_strtoupper(trim($clase->pad_tipo));
            $duplicada = self::query()->where('pad_tipo', $clase->pad_tipo)
                ->where('modo_codigos', $clase->modo_codigos)
                ->whereRaw('codigos = ?::jsonb', [json_encode($codigos)])
                ->when($clase->exists, fn ($q) => $q->whereKeyNot($clase->getKey()))->exists();
            if ($duplicada) {
                throw ValidationException::withMessages(['codigos' => 'Ya existe una clasificación con el mismo PADTIPO y regla de códigos.']);
            }
        });
    }

    public function configuracionMora(): HasOne
    {
        return $this->hasOne(ConfiguracionMora::class);
    }

    public function tributo(): BelongsTo
    {
        return $this->belongsTo(Tributo::class);
    }

    public function deudas(): HasMany
    {
        return $this->hasMany(Deuda::class);
    }
}
