<?php

declare(strict_types=1);

namespace App\Integrations\Institucional\Importacion;

use RuntimeException;

/** El mensaje se guarda tal cual en errores_sincronizacion: en español y sin datos personales. */
class RegistroInvalido extends RuntimeException {}
