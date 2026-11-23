<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

/** Proyección validada sin fabricar datos para completar el modelo local. */
final class PendienteInstitucional
{
    public static function cm(mixed $fila): ?string
    {
        $cm = is_array($fila) ? ($fila['CM'] ?? null) : null;
        if ((! is_string($cm) && ! is_int($cm)) || ! preg_match('/^[0-9]{1,255}$/D', (string) $cm)) {
            return null;
        }

        return ltrim((string) $cm, '0') ?: '0';
    }

    public static function validar(mixed $fila): array
    {
        $errores = [];
        if (! is_array($fila) || array_is_list($fila)) {
            return ['Registro con formato inválido.'];
        }
        if (self::cm($fila) === null) {
            $errores[] = 'CM ausente o inválido.';
        }
        foreach ($fila as $campo => $valor) {
            if (in_array($campo, [...array_values(CamposPendiente::DEUDA), ...array_values(CamposPendiente::PADRON), 'TELEFONO', 'EMAIL'], true)) {
                continue;
            }
            if (! is_scalar($valor) && $valor !== null) {
                $errores[] = 'El registro contiene campos no escalares.';
                break;
            }
        }
        foreach (['PERSONA', 'PADTIPO', 'DOCUMENTO'] as $campo) {
            if (isset($fila[$campo]) && (! is_string($fila[$campo]) || mb_strlen($fila[$campo]) > 255)) {
                $errores[] = "El campo {$campo} no es representable.";
            }
        }
        foreach (['NUMERO_PADRON', 'MATRICULA', 'BLOCK', 'UNIDAD', 'LOCALIDAD', 'TRIBUTOS_DEUDA', 'ANIOS_DEUDA'] as $campo) {
            if (isset($fila[$campo]) && ! is_string($fila[$campo]) && ! is_int($fila[$campo])) {
                $errores[] = "El campo {$campo} no tiene formato textual.";
            }
        }
        if (! array_key_exists('IMPORTE_DEUDA', $fila)) {
            $errores[] = 'Falta el campo IMPORTE_DEUDA.';
        } elseif ($fila['IMPORTE_DEUDA'] !== null) {
            $importe = $fila['IMPORTE_DEUDA'];
            if ((! is_string($importe) && ! is_int($importe))
                || ! preg_match('/^-?([0-9]+)(?:\.([0-9]{1,2}))?$/D', (string) $importe, $partes)
                || strlen(ltrim($partes[1], '0')) > 12) {
                $errores[] = 'El importe no es representable sin pérdida en decimal(14,2).';
            }
        }
        foreach (['DEUDA_DESDE', 'ULTIMO_VENCIMIENTO'] as $campo) {
            $valor = $fila[$campo] ?? null;
            if (! is_string($valor) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $valor, $partes)
                || ! checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
                $errores[] = "Fecha {$campo} ausente o inválida.";
            }
        }
        if ($errores === [] && $fila['DEUDA_DESDE'] > $fila['ULTIMO_VENCIMIENTO']) {
            $errores[] = 'El primer vencimiento es posterior al último.';
        }
        if (isset($fila['CONVENIO']) && ! in_array($fila['CONVENIO'], ['SI', 'NO'], true)) {
            $errores[] = 'Indicador de convenio inválido.';
        }

        return $errores;
    }

    public static function padron(array $fila): array
    {
        $datos = [];
        foreach (['numero_padron' => 'NUMERO_PADRON', 'matricula' => 'MATRICULA', 'bloque' => 'BLOCK',
            'unidad' => 'UNIDAD', 'localidad' => 'LOCALIDAD', 'pad_tipo' => 'PADTIPO'] as $local => $campo) {
            if (array_key_exists($campo, $fila)) {
                $datos[$local] = $fila[$campo] === null ? null : (string) $fila[$campo];
            }
        }

        return $datos;
    }

    public static function deuda(array $fila): array
    {
        return [
            'persona_informada' => isset($fila['PERSONA']) && trim($fila['PERSONA']) !== '' ? trim($fila['PERSONA']) : null,
            'importe_vencido' => $fila['IMPORTE_DEUDA'],
            'fecha_primera_vencida' => $fila['DEUDA_DESDE'],
            'fecha_ultimo_vencimiento' => $fila['ULTIMO_VENCIMIENTO'],
            'convenio_informado' => $fila['CONVENIO'] ?? null,
            'tributos_informados' => $fila['TRIBUTOS_DEUDA'] ?? null,
            'anios_informados' => $fila['ANIOS_DEUDA'] ?? null,
        ];
    }
}
