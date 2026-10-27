<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

final class CedulaUruguaya
{
    public static function normalizar(mixed $documento, bool $validarVerificador = true): ?string
    {
        if (! is_string($documento) && ! is_int($documento)) {
            return null;
        }
        $numero = preg_replace('/[.\-\s]+/u', '', (string) $documento);
        if (! is_string($numero) || ! preg_match('/^[0-9]{7,8}$/D', $numero)) {
            return null;
        }
        $numero = str_pad($numero, 8, '0', STR_PAD_LEFT);
        if ($numero === '00000000') {
            return null;
        }
        if (! $validarVerificador) {
            return $numero;
        }
        $suma = 0;
        foreach ([2, 9, 8, 7, 6, 3, 4] as $indice => $peso) {
            $suma += (int) $numero[$indice] * $peso;
        }

        return (10 - $suma % 10) % 10 === (int) $numero[7] ? $numero : null;
    }
}
