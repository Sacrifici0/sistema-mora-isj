<?php

namespace Tests\Feature;

use App\Models\Reporte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LimpiarReportesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('reportes.disco'));

        $this->freezeTime();
    }

    private function crearReporte(
        array $atributos = [],
        bool $crearArchivo = true
    ): Reporte {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = Reporte::query()->create(array_merge([
            'usuario_id' => $usuario->id,
            'tipo' => Reporte::TIPO_CARTERA,
            'parametros' => [],
            'estado' => Reporte::COMPLETADO,
            'nombre_archivo' => 'Cartera.xlsx',
            'cantidad_registros' => 10,
            'iniciado_en' => now()->subHours(25),
            'finalizado_en' => now()->subHours(25),
            'expira_en' => now()->subHour(),
        ], $atributos));

        if ($crearArchivo) {
            $ruta = "reporte_{$reporte->id}.xlsx";

            Storage::disk(config('reportes.disco'))
                ->put($ruta, 'archivo de prueba');

            $reporte->update([
                'ruta_archivo' => $ruta,
            ]);
        }

        return $reporte;
    }

    public function test_elimina_archivos_expirados(): void
    {
        $reporte = $this->crearReporte();

        $ruta = $reporte->ruta_archivo;

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $reporte->refresh();

        $this->assertSame(
            Reporte::EXPIRADO,
            $reporte->estado
        );

        $this->assertNull(
            $reporte->ruta_archivo
        );

        Storage::disk(config('reportes.disco'))
            ->assertMissing($ruta);
    }

    public function test_conserva_archivos_vigentes(): void
    {
        $reporte = $this->crearReporte([
            'iniciado_en' => now()->subHour(),
            'finalizado_en' => now()->subHour(),
            'expira_en' => now()->addHours(23),
        ]);

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $reporte->refresh();

        $this->assertSame(
            Reporte::COMPLETADO,
            $reporte->estado
        );

        Storage::disk(config('reportes.disco'))
            ->assertExists($reporte->ruta_archivo);
    }

    public function test_expira_reporte_en_el_limite_de_disponibilidad(): void
    {
        $reporte = $this->crearReporte([
            'expira_en' => now(),
        ]);

        $ruta = $reporte->ruta_archivo;

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $this->assertSame(
            Reporte::EXPIRADO,
            $reporte->fresh()->estado
        );

        Storage::disk(config('reportes.disco'))
            ->assertMissing($ruta);
    }

    public function test_expira_reporte_aunque_el_archivo_ya_no_exista(): void
    {
        $reporte = $this->crearReporte([
            'ruta_archivo' => 'inexistente.xlsx',
        ], false);

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $reporte->refresh();

        $this->assertSame(
            Reporte::EXPIRADO,
            $reporte->estado
        );

        $this->assertNull(
            $reporte->ruta_archivo
        );
    }

    public function test_no_modifica_reportes_pendientes(): void
    {
        $reporte = $this->crearReporte([
            'estado' => Reporte::PENDIENTE,
            'iniciado_en' => null,
            'finalizado_en' => null,
            'expira_en' => null,
        ], false);

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $this->assertSame(
            Reporte::PENDIENTE,
            $reporte->fresh()->estado
        );
    }

    public function test_no_modifica_reportes_en_procesamiento(): void
    {
        $reporte = $this->crearReporte([
            'estado' => Reporte::PROCESANDO,
            'iniciado_en' => now(),
            'finalizado_en' => null,
            'expira_en' => null,
        ], false);

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $this->assertSame(
            Reporte::PROCESANDO,
            $reporte->fresh()->estado
        );
    }

    public function test_limpieza_puede_ejecutarse_repetidamente(): void
    {
        $reporte = $this->crearReporte();

        $ruta = $reporte->ruta_archivo;

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $this->assertSame(
            Reporte::EXPIRADO,
            $reporte->fresh()->estado
        );

        Storage::disk(config('reportes.disco'))
            ->assertMissing($ruta);
    }

    public function test_conserva_metadatos_del_reporte_expirado(): void
    {
        $reporte = $this->crearReporte([
            'cantidad_registros' => 1500,
            'parametros' => [
                'q' => '1001',
            ],
        ]);

        $this->artisan('reportes:limpiar')
            ->assertSuccessful();

        $reporte->refresh();

        $this->assertSame(
            Reporte::EXPIRADO,
            $reporte->estado
        );

        $this->assertSame(
            1500,
            $reporte->cantidad_registros
        );

        $this->assertSame(
            'Cartera.xlsx',
            $reporte->nombre_archivo
        );

        $this->assertSame(
            ['q' => '1001'],
            $reporte->parametros
        );

        $this->assertNull(
            $reporte->ruta_archivo
        );
    }
}