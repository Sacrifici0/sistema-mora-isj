<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorSincronizacion extends Model
{
    public const REGISTRO = 'registro';

    public const PAGINA = 'pagina';

    public const DUPLICADO = 'duplicado';

    public const CONEXION = 'conexion';

    public const UPDATED_AT = null;

    protected $table = 'errores_sincronizacion';

    protected $guarded = [];

    public function sincronizacion(): BelongsTo
    {
        return $this->belongsTo(Sincronizacion::class);
    }
}
