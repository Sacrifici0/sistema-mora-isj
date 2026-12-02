<?php

namespace Tests\Unit;

use App\Services\Seguimiento\VentanaCierreAutomatico;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VentanaCierreAutomaticoTest extends TestCase
{
    #[DataProvider('momentosDelCierre')]
    public function test_identifica_el_cierre_pendiente(
        string $momento,
        ?string $esperado
    ): void {
        $ventana = new VentanaCierreAutomatico();

        $fecha = CarbonImmutable::parse(
            $momento,
            'America/Montevideo'
        );

        $this->assertSame(
            $esperado,
            $ventana->fechaPendiente($fecha)
        );
    }

    public static function momentosDelCierre(): array
    {
        return [
            'dia normal' => [
                '2026-11-15 23:30:00',
                null,
            ],

            'antes del cierre' => [
                '2026-11-30 23:29:59',
                null,
            ],

            'inicio del cierre' => [
                '2026-11-30 23:30:00',
                '2026-11-30',
            ],

            'antes de medianoche' => [
                '2026-11-30 23:59:59',
                '2026-11-30',
            ],

            'despues de medianoche' => [
                '2026-12-01 00:15:00',
                '2026-11-30',
            ],

            'recuperacion durante el dia' => [
                '2026-12-01 10:00:00',
                '2026-11-30',
            ],

            'ultimo segundo disponible' => [
                '2026-12-01 23:29:59',
                '2026-11-30',
            ],

            'ventana vencida' => [
                '2026-12-01 23:30:00',
                null,
            ],

            'dos dias despues' => [
                '2026-12-02 10:00:00',
                null,
            ],

            'cambio de anio' => [
                '2027-01-01 10:00:00',
                '2026-12-31',
            ],

            'febrero normal' => [
                '2027-03-01 10:00:00',
                '2027-02-28',
            ],

            'febrero bisiesto' => [
                '2028-03-01 10:00:00',
                '2028-02-29',
            ],
        ];
    }

    public function test_convierte_utc_a_hora_de_montevideo(): void
    {
        $ventana = new VentanaCierreAutomatico();

        $momento = CarbonImmutable::parse(
            '2026-12-01 02:30:00',
            'UTC'
        );

        $this->assertSame(
            '2026-11-30',
            $ventana->fechaPendiente($momento)
        );
    }

    public function test_valida_la_fecha_programada(): void
    {
        $ventana = new VentanaCierreAutomatico();

        $momento = CarbonImmutable::parse(
            '2026-12-01 10:00:00',
            'America/Montevideo'
        );

        $this->assertTrue(
            $ventana->vigente('2026-11-30', $momento)
        );

        $this->assertFalse(
            $ventana->vigente('2026-12-01', $momento)
        );

        $this->assertFalse(
            $ventana->vigente('2026-10-31', $momento)
        );
    }

    public function test_rechaza_un_cierre_vencido(): void
    {
        $ventana = new VentanaCierreAutomatico();

        $momento = CarbonImmutable::parse(
            '2026-12-01 23:30:00',
            'America/Montevideo'
        );

        $this->assertFalse(
            $ventana->vigente('2026-11-30', $momento)
        );
    }

    #[DataProvider('periodicidadesDelCierre')]
    public function test_periodicidades(
        string $fecha,
        array $esperado
    ): void {
        $ventana = new VentanaCierreAutomatico();

        $this->assertSame(
            $esperado,
            $ventana->periodicidades($fecha)
        );
    }

    public static function periodicidadesDelCierre(): array
    {
        return [
            'enero' => ['2027-01-31', [1]],
            'febrero' => ['2027-02-28', [1]],
            'marzo' => ['2027-03-31', [1]],
            'abril' => ['2027-04-30', [1, 4]],
            'mayo' => ['2027-05-31', [1]],
            'junio' => ['2027-06-30', [1]],
            'julio' => ['2027-07-31', [1]],
            'agosto' => ['2027-08-31', [1, 4]],
            'septiembre' => ['2027-09-30', [1]],
            'octubre' => ['2027-10-31', [1]],
            'noviembre' => ['2027-11-30', [1]],
            'diciembre' => ['2027-12-31', [1, 4]],
        ];
    }
}