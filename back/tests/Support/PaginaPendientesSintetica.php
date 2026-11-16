<?php

declare(strict_types=1);

namespace Tests\Support;

/** Datos deterministas y sintéticos; se construye únicamente la página solicitada. */
final class PaginaPendientesSintetica
{
    public static function crear(int $cantidad, int $pagina, int $porPagina = 1000, string $escenario = 'inicial'): array
    {
        $total = $escenario === 'ausencias' ? $cantidad - intdiv($cantidad, 100) : $cantidad;
        $filas = [];
        for ($cm = ($pagina - 1) * $porPagina + 1; $cm <= min($pagina * $porPagina, $total); $cm++) {
            $base = (string) (1000000 + $cm);
            $suma = 0;
            foreach ([2, 9, 8, 7, 6, 3, 4] as $indice => $peso) {
                $suma += (int) $base[$indice] * $peso;
            }
            $filas[] = [
                'CM' => $cm, 'NUMERO_PADRON' => (string) $cm, 'PADTIPO' => 'COM',
                'PERSONA' => "Persona sintética {$cm}", 'DOCUMENTO' => $base.((10 - $suma % 10) % 10),
                'TELEFONO' => null, 'EMAIL' => $cm % 10 === 0 ? "persona{$cm}@example.test" : null,
                'IMPORTE_DEUDA' => $escenario !== 'inicial' && $cm % 100 === 0 ? '1200.25' : '1000.50',
                'TRIBUTOS_DEUDA' => '1, 2', 'ANIOS_DEUDA' => '2025, 2026', 'CONVENIO' => 'NO',
                'DEUDA_DESDE' => '2025-01-15', 'ULTIMO_VENCIMIENTO' => '2026-10-01',
                'CANT_FACT_VENC' => 2, 'CANT_FACT_CON_DEUDA' => 2, 'ANIO_DESDE' => 2025,
                'ANIO_HASTA' => 2026, 'CANT_ANIOS_DEUDA' => 2, 'DEUDA_FACTURAS' => '1000.50',
                'SALDO_A_FAVOR' => '0.00', 'CREDITO_DESCONTADO' => '0.00',
                'DIRECCION' => 'Calle sintética', 'NUMERO_PUERTA' => (string) $cm,
            ];
        }

        return ['data' => $filas, 'meta' => ['total' => $total, 'current_page' => $pagina,
            'per_page' => $porPagina, 'last_page' => max(1, (int) ceil($total / $porPagina)),
            'has_more' => $pagina * $porPagina < $total]];
    }
}
