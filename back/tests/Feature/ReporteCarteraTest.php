<?php

namespace Tests\Feature;

use App\Models\Deuda;
use App\Models\Padron;
use App\Services\Reportes\ReporteCartera;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use ZipArchive;

class ReporteCarteraTest extends TestCase
{
    use DatabaseMigrations;

    private const ENCABEZADOS = [
        'CM',
        'Padrón',
        'Tributo',
        'Deuda vencida',
        'Días de mora',
        'Tiene convenio',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('reportes.disco'));

        $this->travelTo(
            now('America/Montevideo')
                ->setDate(2026, 11, 30)
                ->setTime(12, 0)
        );
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function crearDeuda(
        string $cm,
        array $atributos = [],
        array $atributosPadron = []
    ): Deuda {
        $padron = Padron::factory()->create(
            array_merge([
                'cm' => $cm,
                'numero_padron' => $cm,
            ], $atributosPadron)
        );

        return Deuda::factory()
            ->vencida(120, 15000.50)
            ->create(array_merge([
                'padron_id' => $padron->id,
                'tributos_informados' => '201, 2401, 3101',
                'convenio_informado' => 'NO',
            ], $atributos));
    }

    private function generarYLeer(
        array $filtros = []
    ): array {
        $ruta = Storage::disk(
            config('reportes.disco')
        )->path('cartera_test.xlsx');

        $cantidad = app(ReporteCartera::class)
            ->generar($filtros, $ruta);

        $this->assertFileExists($ruta);

        $reader = new Reader();

        $hojas = [];

        $reader->open($ruta);

        try {
            foreach ($reader->getSheetIterator() as $hoja) {
                $filas = [];

                foreach ($hoja->getRowIterator() as $fila) {
                    $filas[] = $fila->toArray();
                }

                $hojas[$hoja->getName()] = $filas;
            }
        } finally {
            $reader->close();
        }

        $this->assertCount(1, $hojas);

        $this->assertArrayHasKey('Cartera', $hojas);

        $filas = $hojas['Cartera'];

        $this->assertSame(
            self::ENCABEZADOS,
            $filas[0]
        );

        $this->assertSame(
            $cantidad,
            count($filas) - 1
        );

        foreach ($filas as $fila) {
            $this->assertCount(6, $fila);
        }

        return [
            'cantidad' => $cantidad,
            'filas' => array_slice($filas, 1),
            'ruta' => $ruta,
        ];
    }

    public function test_genera_una_unica_hoja_con_seis_columnas(): void
    {
        $this->crearDeuda('1001');

        $resultado = $this->generarYLeer();

        $this->assertSame(
            1,
            $resultado['cantidad']
        );
    }

    public function test_conserva_cm_y_padron_como_texto(): void
    {
        $this->crearDeuda(
            '1001',
            [],
            ['numero_padron' => '2001']
        );

        $resultado = $this->generarYLeer();

        $fila = $resultado['filas'][0];

        $this->assertSame('1001', $fila[0]);
        $this->assertSame('2001', $fila[1]);

        $this->assertIsString($fila[0]);
        $this->assertIsString($fila[1]);
    }

    public function test_conserva_todos_los_tributos_informados(): void
    {
        $this->crearDeuda('1001', [
            'tributos_informados' => '201, 2401, 3101, 3801',
        ]);

        $resultado = $this->generarYLeer();

        $this->assertSame(
            '201, 2401, 3101, 3801',
            $resultado['filas'][0][2]
        );
    }

    public function test_utiliza_nombre_del_tributo_si_no_hay_codigos_informados(): void
    {
        $deuda = $this->crearDeuda('1001', [
            'tributos_informados' => null,
        ]);

        $nombreTributo = $deuda->tributo->nombre;

        $resultado = $this->generarYLeer();

        $this->assertSame(
            $nombreTributo,
            $resultado['filas'][0][2]
        );
    }

    #[Group('CAR-04')]
    public function test_importe_vencido_es_numerico_y_conserva_decimales(): void
    {
        $this->crearDeuda('1001', [
            'importe_vencido' => 15000.50,
        ]);

        $resultado = $this->generarYLeer();

        $importe = $resultado['filas'][0][3];

        $this->assertIsFloat($importe);

        $this->assertEqualsWithDelta(
            15000.50,
            $importe,
            0.001
        );
    }

    public function test_calcula_los_dias_de_mora_actuales(): void
    {
        $this->crearDeuda('1001', [
            'dias_mora' => 10,
            'fecha_primera_vencida' => now(
                'America/Montevideo'
            )->subDays(120)->toDateString(),
        ]);

        $resultado = $this->generarYLeer();

        $this->assertSame(
            120,
            $resultado['filas'][0][4]
        );
    }

    #[Group('PAG-01')]
    public function test_representa_correctamente_los_convenios(): void
    {
        $this->crearDeuda('1001', [
            'convenio_informado' => 'SI',
        ]);

        $this->crearDeuda('1002', [
            'convenio_informado' => 'NO',
        ]);

        $this->crearDeuda('1003', [
            'convenio_informado' => null,
        ]);

        $resultado = $this->generarYLeer();

        $this->assertSame(
            ['Sí', 'No', 'Sin informar'],
            array_column($resultado['filas'], 5)
        );
    }

    public function test_respeta_la_busqueda_por_cm(): void
    {
        $this->crearDeuda('910000001');
        $this->crearDeuda('920000002');
        $this->crearDeuda('930000003');

        $resultado = $this->generarYLeer([
            'q' => '910000001',
        ]);

        $this->assertSame(
            1,
            $resultado['cantidad']
        );

        $this->assertSame(
            '910000001',
            $resultado['filas'][0][0]
        );
    }

    #[Group('CAR-02')]
    public function test_respeta_el_filtro_con_convenio_informado(): void
    {
        $this->crearDeuda('1001', [
            'convenio_informado' => 'SI',
        ]);

        $this->crearDeuda('1002', [
            'convenio_informado' => 'NO',
        ]);

        $resultado = $this->generarYLeer([
            'convenio_informado' => 'SI',
        ]);

        $this->assertSame(1, $resultado['cantidad']);

        $this->assertSame(
            '1001',
            $resultado['filas'][0][0]
        );

        $this->assertSame(
            'Sí',
            $resultado['filas'][0][5]
        );
    }

    #[Group('CAR-02')]
    public function test_respeta_el_filtro_sin_convenio_informado(): void
    {
        $this->crearDeuda('1001', [
            'convenio_informado' => 'SI',
        ]);

        $this->crearDeuda('1002', [
            'convenio_informado' => 'NO',
        ]);

        $resultado = $this->generarYLeer([
            'convenio_informado' => 'NO',
        ]);

        $this->assertSame(1, $resultado['cantidad']);

        $this->assertSame(
            '1002',
            $resultado['filas'][0][0]
        );

        $this->assertSame(
            'No',
            $resultado['filas'][0][5]
        );
    }

    #[Group('CAR-02')]
    public function test_respeta_el_importe_minimo(): void
    {
        $this->crearDeuda('1001', [
            'importe_vencido' => 500,
        ]);

        $this->crearDeuda('1002', [
            'importe_vencido' => 1000,
        ]);

        $this->crearDeuda('1003', [
            'importe_vencido' => 1500,
        ]);

        $resultado = $this->generarYLeer([
            'importe_min' => 1000,
        ]);

        $this->assertSame(2, $resultado['cantidad']);

        $this->assertSame(
            ['1002', '1003'],
            array_column($resultado['filas'], 0)
        );
    }

    public function test_cartera_activa_excluye_deudas_pagadas(): void
    {
        $this->crearDeuda('1001');

        $this->crearDeuda('1002', [
            'estado' => 'pagada',
            'importe_vencido' => 0,
        ]);

        $resultado = $this->generarYLeer([
            'seccion' => 'activas',
        ]);

        $this->assertSame(1, $resultado['cantidad']);

        $this->assertSame(
            '1001',
            $resultado['filas'][0][0]
        );
    }

    public function test_cartera_pagada_solo_incluye_deudas_pagadas(): void
    {
        $this->crearDeuda('1001');

        $this->crearDeuda('1002', [
            'estado' => 'pagada',
            'importe_vencido' => 0,
        ]);

        $resultado = $this->generarYLeer([
            'seccion' => 'pagadas',
        ]);

        $this->assertSame(1, $resultado['cantidad']);

        $this->assertSame(
            '1002',
            $resultado['filas'][0][0]
        );
    }

    public function test_sin_resultados_genera_excel_valido(): void
    {
        $this->crearDeuda('1001');

        $resultado = $this->generarYLeer([
            'q' => 'CM-INEXISTENTE-TEST',
        ]);

        $this->assertSame(0, $resultado['cantidad']);

        $this->assertSame([], $resultado['filas']);
    }

    #[Group('CAR-04')]
    public function test_exporta_todos_los_registros_sin_paginacion(): void
    {
        // Forzar bloques pequeños para comprobar
        // que no se pierden registros entre bloques.
        config([
            'reportes.tamano_bloque' => 10,
        ]);

        $esperados = [];

        for ($i = 1; $i <= 35; $i++) {
            $cm = (string) (100000 + $i);

            $this->crearDeuda($cm);

            $esperados[] = $cm;
        }

        $resultado = $this->generarYLeer();

        $this->assertSame(35, $resultado['cantidad']);

        $this->assertSame(
            $esperados,
            array_column($resultado['filas'], 0)
        );
    }

    public function test_aplica_autofiltros_y_congela_el_encabezado(): void
    {
        $this->crearDeuda('1001');
        $this->crearDeuda('1002');

        $resultado = $this->generarYLeer();

        $zip = new ZipArchive();

        $this->assertTrue(
            $zip->open($resultado['ruta'])
        );

        try {
            $xml = $zip->getFromName(
                'xl/worksheets/sheet1.xml'
            );

            $this->assertIsString($xml);

            $this->assertStringContainsString(
                '<autoFilter ref="A1:F3"',
                $xml
            );

            $this->assertStringContainsString(
                'state="frozen"',
                $xml
            );

            $this->assertStringContainsString(
                'topLeftCell="A2"',
                $xml
            );
        } finally {
            $zip->close();
        }
    }
}