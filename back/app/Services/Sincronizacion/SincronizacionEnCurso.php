<?php

declare(strict_types=1);

namespace App\Services\Sincronizacion;

use RuntimeException;

class SincronizacionEnCurso extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ya hay una sincronización en curso.');
    }
}
