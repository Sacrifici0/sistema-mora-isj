<?php

namespace App\Services\Seguimiento;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class VentanaCierreAutomatico
{
    public const ZONA_HORARIA = 'America/Montevideo';

    public const HORAS_RECUPERACION = 24;

    public function fechaPendiente(
        ?CarbonInterface $momento = null
    ): ?string {
        $ahora = $momento
            ? CarbonImmutable::instance($momento)
                ->setTimezone(self::ZONA_HORARIA)
            : CarbonImmutable::now(self::ZONA_HORARIA);

        $cierreActual = $ahora
            ->endOfMonth()
            ->setTime(23, 30, 0);

        $cierreAnterior = $ahora
            ->startOfMonth()
            ->subDay()
            ->setTime(23, 30, 0);

        foreach ([$cierreActual, $cierreAnterior] as $cierre) {
            if (
                $ahora->greaterThanOrEqualTo($cierre)
                && $ahora->lessThan(
                    $cierre->addHours(self::HORAS_RECUPERACION)
                )
            ) {
                return $cierre->toDateString();
            }
        }

        return null;
    }

    public function vigente(
        string $fechaProgramada,
        ?CarbonInterface $momento = null
    ): bool {
        return $this->fechaPendiente($momento)
            === $fechaProgramada;
    }

    public function periodicidades(
        string $fechaProgramada
    ): array {
        $fecha = CarbonImmutable::parse(
            $fechaProgramada,
            self::ZONA_HORARIA
        );

        return $fecha->month % 4 === 0
            ? [1, 4]
            : [1];
    }
}