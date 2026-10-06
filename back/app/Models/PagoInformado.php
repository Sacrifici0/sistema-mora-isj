<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoInformado extends Model
{
    protected $table = 'pagos_informados';

    protected $guarded = [];

    protected $casts = [
        'fecha_pago' => 'datetime',
        'fecha_informado' => 'datetime',
        'importe' => 'decimal:2',
    ];

    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
    }

    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }
}
