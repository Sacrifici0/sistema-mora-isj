<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RevisionPendiente extends Model
{
    protected $table = 'revisiones_pendientes';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['importe_institucional' => 'decimal:2'];
}
