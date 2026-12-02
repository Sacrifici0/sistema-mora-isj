<?php

declare(strict_types=1);

namespace App\Services\Seguimiento;

use App\Models\CorteMuestra;
use App\Models\Fuente;
use Carbon\CarbonImmutable;

class PeriodoInstitucionalSeguimiento
{
    private const ZONA_HORARIA = 'America/Montevideo';

    public function calcular(
        CorteMuestra $desde,
        CorteMuestra $hasta
    ): array {
        $referenciasDesde = collect(
            $desde->importaciones ?? []
        )->keyBy('fuente_id');

        $referenciasHasta = collect(
            $hasta->importaciones ?? []
        )->keyBy('fuente_id');

        $fuentes = Fuente::query()
            ->whereIn('nombre', Fuente::INSTITUCIONALES)
            ->get(['id', 'nombre']);

        $periodos = [];

        foreach ($fuentes as $fuente) {
            $anterior = $referenciasDesde->get(
                $fuente->id
            );

            $posterior = $referenciasHasta->get(
                $fuente->id
            );

            $periodos[$fuente->nombre] =
                $this->periodoFuente(
                    $fuente->id,
                    $anterior,
                    $posterior
                );
        }

        return $periodos;
    }

    private function periodoFuente(
        int $fuenteId,
        ?array $anterior,
        ?array $posterior
    ): array {
        $resultado = [
            'fuente_id' => $fuenteId,
            'importacion_desde_id' =>
                $anterior['id'] ?? null,
            'importacion_hasta_id' =>
                $posterior['id'] ?? null,
            'estado' => 'sin_referencia',
            'inicio' => null,
            'fin' => null,
            'fecha_desde' => null,
            'fecha_hasta_exclusiva' => null,
        ];

        if (
            empty($anterior['id'])
            || empty($posterior['id'])
            || empty($anterior['fecha_inicio'])
            || empty($posterior['fecha_inicio'])
        ) {
            return $resultado;
        }

        $inicio = CarbonImmutable::parse(
            $anterior['fecha_inicio']
        )->setTimezone(self::ZONA_HORARIA);

        $fin = CarbonImmutable::parse(
            $posterior['fecha_inicio']
        )->setTimezone(self::ZONA_HORARIA);

        $resultado['inicio'] =
            $inicio->toIso8601String();

        $resultado['fin'] =
            $fin->toIso8601String();

        if (
            (int) $anterior['id']
            === (int) $posterior['id']
        ) {
            $resultado['estado'] =
                'sin_nueva_importacion';

            return $resultado;
        }

        if ($fin->lessThanOrEqualTo($inicio)) {
            $resultado['estado'] =
                'periodo_invalido';

            return $resultado;
        }

        return [
            ...$resultado,
            'estado' => 'disponible',
            'fecha_desde' =>
                $inicio->toDateString(),
            'fecha_hasta_exclusiva' =>
                $fin->addDay()->toDateString(),
        ];
    }
}