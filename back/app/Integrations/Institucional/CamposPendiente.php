<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use Illuminate\Database\Eloquent\Model;

/** Los campos opcionales inválidos no impiden actualizar los demás datos válidos. */
final class CamposPendiente
{
    public const DEUDA = [
        'cant_fact_venc' => 'CANT_FACT_VENC', 'cant_fact_con_deuda' => 'CANT_FACT_CON_DEUDA',
        'anio_desde' => 'ANIO_DESDE', 'anio_hasta' => 'ANIO_HASTA', 'cant_anios_deuda' => 'CANT_ANIOS_DEUDA',
        'deuda_facturas' => 'DEUDA_FACTURAS', 'saldo_a_favor' => 'SALDO_A_FAVOR', 'credito_descontado' => 'CREDITO_DESCONTADO',
    ];

    public const PADRON = ['direccion' => 'DIRECCION', 'numero_puerta' => 'NUMERO_PUERTA'];

    public static function aplicar(Model $modelo, array $fila, array $campos, array &$incidencias): void
    {
        $datos = self::proyectar($fila, $campos, $incidencias);
        // PostgreSQL JSONB reordena claves; eso no constituye un cambio funcional.
        if ($modelo->estado_campos_institucionales == $datos['estado_campos_institucionales']) {
            unset($datos['estado_campos_institucionales']);
        }
        $modelo->fill($datos);
    }

    public static function proyectar(array $fila, array $campos, array &$incidencias): array
    {
        $datos = [];
        $estados = [];
        foreach ($campos as $local => $campo) {
            $valor = $fila[$campo] ?? null;
            if ($valor === null || (is_string($valor) && trim($valor) === '')) {
                $estados[$local] = 'no_informado';

                continue;
            }
            $valido = is_string($valor) || is_int($valor);
            if (in_array($local, ['deuda_facturas', 'saldo_a_favor', 'credito_descontado'], true)) {
                $valido = $valido && preg_match('/^-?([0-9]+)(?:\.([0-9]{1,2}))?$/D', (string) $valor, $partes)
                    && strlen(ltrim($partes[1], '0')) <= 12;
            } elseif (array_key_exists($local, self::DEUDA)) {
                $valido = $valido && preg_match('/^[0-9]{1,10}$/D', (string) $valor)
                    && (int) $valor <= (str_starts_with($local, 'anio_') ? 9999 : 2147483647);
            } else {
                $valido = $valido && mb_strlen((string) $valor) <= 255;
            }
            $estados[$local] = $valido ? 'informado' : 'invalido';
            if ($valido) {
                $datos[$local] = (string) $valor;
            } else {
                $incidencias[] = "El campo {$campo} es inválido; se conserva el último valor válido si existe.";
            }
        }

        return [...$datos, 'estado_campos_institucionales' => $estados];
    }
}
