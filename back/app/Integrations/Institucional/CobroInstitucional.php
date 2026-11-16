<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use InvalidArgumentException;

/** Identidad de la información recibida por padrón, sin atribuir facturas ni pagos. */
final class CobroInstitucional
{
    public static function identificador(mixed $valor): ?string
    {
        if ((! is_string($valor) && ! is_int($valor)) || ! preg_match('/^[0-9]{1,255}$/D', (string) $valor)) {
            return null;
        }

        return ltrim((string) $valor, '0') ?: '0';
    }

    public static function validar(mixed $fila): array
    {
        if (! is_array($fila) || array_is_list($fila)) {
            return ['Registro de cobro con formato inválido.'];
        }
        $errores = [];
        if (isset($fila['MOTIVO_ANULACION']) && (! is_string($fila['MOTIVO_ANULACION']) || mb_strlen($fila['MOTIVO_ANULACION']) > 1000)) {
            $errores[] = 'El motivo de anulación tiene un formato inválido.';
        }
        foreach (['CM', 'NUMERO_COBRO'] as $campo) {
            if (self::identificador($fila[$campo] ?? null) === null) {
                $errores[] = "El campo {$campo} está ausente o es inválido.";
            }
        }
        $fecha = $fila['FECHA_COBRO'] ?? null;
        if (! is_string($fecha)
            || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: ([0-1]\d|2[0-3]):([0-5]\d):([0-5]\d))?$/D', $fecha, $partes)
            || ! checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
            $errores[] = 'Fecha de cobro ausente o inválida.';
        }
        if (! array_key_exists('IMPORTE_TOTAL', $fila)) {
            $errores[] = 'Falta el campo IMPORTE_TOTAL.';
        } elseif ($fila['IMPORTE_TOTAL'] !== null) {
            $importe = $fila['IMPORTE_TOTAL'];
            if ((! is_string($importe) && ! is_int($importe))
                || ! preg_match('/^-?([0-9]+)(?:\.([0-9]{1,2}))?$/D', (string) $importe, $partes)
                || strlen(ltrim($partes[1], '0')) > 18) {
                $errores[] = 'El importe no es representable sin pérdida en decimal(20,2).';
            }
        }
        foreach ($fila as $valor) {
            if (! is_scalar($valor) && $valor !== null) {
                $errores[] = 'El registro contiene campos no escalares.';
                break;
            }
        }

        return $errores;
    }

    public static function proyectar(array $fila): array
    {
        if (self::validar($fila) !== []) {
            throw new InvalidArgumentException('El cobro contiene datos inválidos; debe conservarse como incidencia.');
        }

        return [
            'cm' => self::identificador($fila['CM']),
            'numero_cobro' => self::identificador($fila['NUMERO_COBRO']),
            'fecha_cobro' => substr($fila['FECHA_COBRO'], 0, 10),
            'hora_cobro' => strlen($fila['FECHA_COBRO']) === 19 ? substr($fila['FECHA_COBRO'], 11) : null,
            'importe_informado' => $fila['IMPORTE_TOTAL'] === null ? null : (string) $fila['IMPORTE_TOTAL'],
            'motivo_anulacion' => $fila['MOTIVO_ANULACION'] ?? null,
        ];
    }
}
