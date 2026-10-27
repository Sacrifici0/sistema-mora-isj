<?php

namespace App\Services\Cartera;

use Illuminate\Database\Eloquent\Builder;

/** Política institucional: clases por tipo de padrón y códigos informados, no por mora. */
class ClasificacionDeudor
{
    private const REGLAS = [
        'ciu' => ['nombre' => 'CIU', 'tipo' => 'CIU', 'codigos' => ['201', '301', '2401', '3101', '3801']],
        'cir' => ['nombre' => 'CIR', 'tipo' => 'CIR', 'codigos' => ['101', '3802']],
        'ley_12700' => ['nombre' => 'Impuesto Ley 12.700', 'tipo' => 'SEM', 'codigos' => ['35701', '801', '802']],
        'concesiones' => ['nombre' => 'Concesiones', 'tipo' => 'FAC', 'codigos' => ['10206', '7502', '7503'], 'excluir' => true],
        'piscina_fraternidad' => ['nombre' => 'Instituciones Piscina Fraternidad', 'tipo' => 'FAC', 'codigos' => ['10206']],
        'hogar_estudiantil' => ['nombre' => 'Hogar estudiantil', 'tipo' => 'FAC', 'codigos' => ['7502', '7503']],
    ];

    public static function catalogo(): array
    {
        $catalogo = [];
        foreach (self::REGLAS as $codigo => $regla) {
            $catalogo[] = ['codigo' => $codigo, 'nombre' => $regla['nombre']];
        }

        return $catalogo;
    }

    public static function clasificar(?string $tipo, ?string $tributos): array
    {
        $codigos = [];
        foreach (preg_split('/[,;\s]+/', trim($tributos ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $valor) {
            if (preg_match('/^[0-9]+$/D', $valor)) {
                $codigos[] = ltrim($valor, '0') ?: '0';
            }
        }
        $clases = [];
        foreach (self::REGLAS as $codigo => $regla) {
            if (strtoupper(trim($tipo ?? '')) !== $regla['tipo']) {
                continue;
            }
            $coinciden = ($regla['excluir'] ?? false)
                ? array_diff($codigos, $regla['codigos']) : array_intersect($codigos, $regla['codigos']);
            if ($coinciden !== []) {
                $clases[] = ['codigo' => $codigo, 'nombre' => $regla['nombre']];
            }
        }

        return $clases;
    }

    public static function filtrar(Builder $query, string $codigo): void
    {
        $regla = self::REGLAS[$codigo];
        $query->whereHas('padron', fn ($p) => $p->whereRaw('UPPER(TRIM(pad_tipo)) = ?', [$regla['tipo']]));
        $operador = ($regla['excluir'] ?? false) ? 'NOT IN' : 'IN';
        $marcadores = implode(',', array_fill(0, count($regla['codigos']), '?'));
        // EXISTS conserva una fila por deuda, incluso con varios tributos coincidentes.
        $query->whereRaw("EXISTS (SELECT 1 FROM regexp_split_to_table(COALESCE(deudas.tributos_informados, ''), '[,;\\s]+') AS t(codigo)
            WHERE t.codigo ~ '^[0-9]+$' AND COALESCE(NULLIF(LTRIM(t.codigo, '0'), ''), '0') {$operador} ({$marcadores}))", $regla['codigos']);
    }
}
