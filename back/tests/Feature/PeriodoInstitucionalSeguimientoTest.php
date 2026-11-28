<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CorteMuestra;
use App\Models\Fuente;
use App\Services\Seguimiento\PeriodoInstitucionalSeguimiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeriodoInstitucionalSeguimientoTest extends TestCase
{
    use RefreshDatabase;

    private Fuente $geo;
    private Fuente $sucive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->geo = Fuente::factory()->create([
            'nombre' => Fuente::GEO_TRIBUTO,
        ]);

        $this->sucive = Fuente::factory()->create([
            'nombre' => Fuente::SUCIVE,
        ]);
    }

    private function referencia(
        Fuente $fuente,
        int $id,
        string $fecha
    ): array {
        return [
            'id' => $id,
            'fuente_id' => $fuente->id,
            'fecha_inicio' => $fecha,
        ];
    }

    private function corte(
        string $fecha,
        array $referencias
    ): CorteMuestra {
        return new CorteMuestra([
            'fecha_corte' => substr($fecha, 0, 10),
            'generado_en' => $fecha,
            'tipo' => CorteMuestra::MANUAL,
            'importaciones' => $referencias,
            'sincronizacion_en_curso' => false,
        ]);
    }

    private function calcular(
        CorteMuestra $desde,
        CorteMuestra $hasta
    ): array {
        return app(
            PeriodoInstitucionalSeguimiento::class
        )->calcular($desde, $hasta);
    }

    public function test_utiliza_fecha_institucional_y_no_fecha_del_corte(): void
    {
        $desde = $this->corte(
            '2027-01-05 15:00:00',
            [
                $this->referencia(
                    $this->geo,
                    1,
                    '2027-01-01T15:00:00+00:00'
                ),
            ]
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [
                $this->referencia(
                    $this->geo,
                    2,
                    '2027-02-01T15:00:00+00:00'
                ),
            ]
        );

        $periodo = $this->calcular(
            $desde,
            $hasta
        )[Fuente::GEO_TRIBUTO];

        $this->assertSame(
            'disponible',
            $periodo['estado']
        );

        $this->assertSame(
            '2027-01-01',
            $periodo['fecha_desde']
        );

        $this->assertSame(
            '2027-02-02',
            $periodo['fecha_hasta_exclusiva']
        );

        $this->assertSame(
            '2027-01-01T12:00:00-03:00',
            $periodo['inicio']
        );

        $this->assertSame(
            '2027-02-01T12:00:00-03:00',
            $periodo['fin']
        );
    }

    public function test_cada_fuente_utiliza_su_propio_periodo(): void
    {
        $desde = $this->corte(
            '2027-01-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 1,
                    '2027-01-01T15:00:00+00:00'
                ),
                $this->referencia(
                    $this->sucive, 2,
                    '2027-01-03T15:00:00+00:00'
                ),
            ]
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 3,
                    '2027-02-01T15:00:00+00:00'
                ),
                $this->referencia(
                    $this->sucive, 4,
                    '2027-02-04T15:00:00+00:00'
                ),
            ]
        );

        $periodos = $this->calcular($desde, $hasta);

        $geo = $periodos[Fuente::GEO_TRIBUTO];
        $sucive = $periodos[Fuente::SUCIVE];

        $this->assertSame('disponible', $geo['estado']);
        $this->assertSame('disponible', $sucive['estado']);

        $this->assertSame(
            '2027-01-01',
            $geo['fecha_desde']
        );

        $this->assertSame(
            '2027-02-02',
            $geo['fecha_hasta_exclusiva']
        );

        $this->assertSame(
            '2027-01-03',
            $sucive['fecha_desde']
        );

        $this->assertSame(
            '2027-02-05',
            $sucive['fecha_hasta_exclusiva']
        );
    }

    public function test_misma_importacion_no_genera_nuevo_periodo(): void
    {
        $referencia = $this->referencia(
            $this->geo,
            1,
            '2027-01-01T15:00:00+00:00'
        );

        $desde = $this->corte(
            '2027-01-05 15:00:00',
            [$referencia]
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [$referencia]
        );

        $periodo = $this->calcular(
            $desde,
            $hasta
        )[Fuente::GEO_TRIBUTO];

        $this->assertSame(
            'sin_nueva_importacion',
            $periodo['estado']
        );

        $this->assertNull($periodo['fecha_desde']);

        $this->assertNull(
            $periodo['fecha_hasta_exclusiva']
        );
    }

    public function test_solo_una_fuente_tiene_nueva_importacion(): void
    {
        $referenciaSucive = $this->referencia(
            $this->sucive,
            2,
            '2027-01-01T15:00:00+00:00'
        );

        $desde = $this->corte(
            '2027-01-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 1,
                    '2027-01-01T15:00:00+00:00'
                ),
                $referenciaSucive,
            ]
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 3,
                    '2027-02-01T15:00:00+00:00'
                ),
                $referenciaSucive,
            ]
        );

        $periodos = $this->calcular($desde, $hasta);

        $this->assertSame(
            'disponible',
            $periodos[Fuente::GEO_TRIBUTO]['estado']
        );

        $this->assertSame(
            'sin_nueva_importacion',
            $periodos[Fuente::SUCIVE]['estado']
        );

        $this->assertNull(
            $periodos[Fuente::SUCIVE]['fecha_desde']
        );
    }

    public function test_referencia_faltante_no_genera_periodo(): void
    {
        $desde = $this->corte(
            '2027-01-05 15:00:00',
            []
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 1,
                    '2027-02-01T15:00:00+00:00'
                ),
            ]
        );

        $periodo = $this->calcular(
            $desde,
            $hasta
        )[Fuente::GEO_TRIBUTO];

        $this->assertSame(
            'sin_referencia',
            $periodo['estado']
        );

        $this->assertNull($periodo['fecha_desde']);

        $this->assertNull(
            $periodo['fecha_hasta_exclusiva']
        );
    }

    public function test_referencias_en_orden_incorrecto(): void
    {
        $desde = $this->corte(
            '2027-01-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 1,
                    '2027-01-04T15:00:00+00:00'
                ),
            ]
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 2,
                    '2027-01-02T15:00:00+00:00'
                ),
            ]
        );

        $periodo = $this->calcular(
            $desde,
            $hasta
        )[Fuente::GEO_TRIBUTO];

        $this->assertSame(
            'periodo_invalido',
            $periodo['estado']
        );

        $this->assertNull($periodo['fecha_desde']);

        $this->assertNull(
            $periodo['fecha_hasta_exclusiva']
        );
    }

    public function test_respeta_zona_horaria_de_uruguay(): void
    {
        $desde = $this->corte(
            '2027-01-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 1,
                    '2027-01-02T01:00:00+00:00'
                ),
            ]
        );

        $hasta = $this->corte(
            '2027-02-05 15:00:00',
            [
                $this->referencia(
                    $this->geo, 2,
                    '2027-02-02T01:00:00+00:00'
                ),
            ]
        );

        $periodo = $this->calcular(
            $desde,
            $hasta
        )[Fuente::GEO_TRIBUTO];

        $this->assertSame(
            '2027-01-01',
            $periodo['fecha_desde']
        );

        $this->assertSame(
            '2027-02-02',
            $periodo['fecha_hasta_exclusiva']
        );

        $this->assertSame(
            '2027-01-01T22:00:00-03:00',
            $periodo['inicio']
        );

        $this->assertSame(
            '2027-02-01T22:00:00-03:00',
            $periodo['fin']
        );
    }
}