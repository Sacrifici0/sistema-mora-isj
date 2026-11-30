<?php

namespace Tests\Feature;

use App\Jobs\GenerarReporteJob;
use App\Models\Deuda;
use App\Models\Reporte;
use App\Models\User;
use App\Services\Reportes\ReporteCartera;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class GenerarReporteJobTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('reportes.disco'));
    }

    private function crearReporte(
        ?User $usuario = null,
        array $atributos = []
    ): Reporte {
        $usuario ??= $this->usuarioCon('ver_cartera');

        return Reporte::query()->create(array_merge([
            'usuario_id' => $usuario->id,
            'tipo' => Reporte::TIPO_CARTERA,
            'parametros' => [],
            'estado' => Reporte::PENDIENTE,
        ], $atributos));
    }

    private function ejecutar(Reporte $reporte): void
    {
        $job = new GenerarReporteJob($reporte->id);

        $job->handle(app(ReporteCartera::class));
    }

    public function test_genera_un_reporte_real_correctamente(): void
    {
        Deuda::factory()
            ->count(3)
            ->vencida()
            ->create();

        $reporte = $this->crearReporte();

        $this->ejecutar($reporte);

        $reporte->refresh();

        $this->assertSame(
            Reporte::COMPLETADO,
            $reporte->estado
        );

        $this->assertSame(
            'Cartera.xlsx',
            $reporte->nombre_archivo
        );

        $this->assertSame(
            3,
            $reporte->cantidad_registros
        );

        $this->assertNotNull($reporte->iniciado_en);
        $this->assertNotNull($reporte->finalizado_en);
        $this->assertNotNull($reporte->expira_en);
        $this->assertNull($reporte->error);

        $disco = Storage::disk(config('reportes.disco'));

        $disco->assertExists($reporte->ruta_archivo);

        $this->assertSame(
            'private',
            $disco->getVisibility($reporte->ruta_archivo)
        );

        $disco->assertMissing(
            "reporte_{$reporte->id}.part.xlsx"
        );

        $zip = new ZipArchive();

        $this->assertTrue(
            $zip->open(
                $disco->path($reporte->ruta_archivo)
            )
        );

        $zip->close();
    }

    public function test_reporte_disponible_durante_24_horas(): void
    {
        $this->freezeTime();

        $reporte = $this->crearReporte();

        $this->ejecutar($reporte);

        $reporte->refresh();

        $this->assertTrue($reporte->disponible());

        $this->assertEquals(
            $reporte->finalizado_en->copy()->addHours(24),
            $reporte->expira_en
        );

        $this->travel(23)->hours();

        $this->assertTrue($reporte->disponible());

        $this->travel(2)->hours();

        $this->assertFalse($reporte->disponible());
    }

    public function test_pasa_a_procesando_antes_de_generar(): void
    {
        $reporte = $this->crearReporte();

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldReceive('generar')
            ->once()
            ->andReturnUsing(function (
                array $filtros,
                string $ruta
            ) use ($reporte) {
                $actual = $reporte->fresh();

                $this->assertSame(
                    Reporte::PROCESANDO,
                    $actual->estado
                );

                $this->assertNotNull(
                    $actual->iniciado_en
                );

                file_put_contents(
                    $ruta,
                    'archivo simulado'
                );

                return 5;
            });

        $this->ejecutar($reporte);

        $reporte->refresh();

        $this->assertSame(
            Reporte::COMPLETADO,
            $reporte->estado
        );

        $this->assertSame(
            5,
            $reporte->cantidad_registros
        );
    }

    public function test_no_vuelve_a_generar_un_reporte_completado(): void
    {
        $reporte = $this->crearReporte();

        $this->ejecutar($reporte);

        $reporte->refresh();

        $ruta = $reporte->ruta_archivo;
        $finalizado = $reporte->finalizado_en;

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldNotReceive('generar');

        $this->ejecutar($reporte);

        $reporte->refresh();

        $this->assertSame(
            Reporte::COMPLETADO,
            $reporte->estado
        );

        $this->assertSame(
            $ruta,
            $reporte->ruta_archivo
        );

        $this->assertEquals(
            $finalizado,
            $reporte->finalizado_en
        );
    }

    public function test_no_duplica_un_reporte_en_procesamiento(): void
    {
        $reporte = $this->crearReporte(null, [
            'estado' => Reporte::PROCESANDO,
            'iniciado_en' => now(),
        ]);

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldNotReceive('generar');

        $this->ejecutar($reporte);

        $this->assertSame(
            Reporte::PROCESANDO,
            $reporte->fresh()->estado
        );
    }

    public function test_error_de_generacion_marca_reporte_fallido(): void
    {
        $reporte = $this->crearReporte();

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldReceive('generar')
            ->once()
            ->andReturnUsing(function (
                array $filtros,
                string $ruta
            ) {
                file_put_contents(
                    $ruta,
                    'archivo incompleto'
                );

                throw new RuntimeException(
                    'Error simulado de generación'
                );
            });

        $job = new GenerarReporteJob($reporte->id);

        try {
            $job->handle($generador);

            $this->fail(
                'Se esperaba una excepción.'
            );
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Error simulado de generación',
                $e->getMessage()
            );

            // Simular la llamada que realiza Laravel
            // cuando el trabajo falla definitivamente.
            $job->failed($e);
        }

        $reporte->refresh();

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->estado
        );

        $this->assertNotNull(
            $reporte->finalizado_en
        );

        $this->assertNotNull($reporte->error);
        $this->assertNull($reporte->ruta_archivo);

        $disco = Storage::disk(config('reportes.disco'));

        $disco->assertMissing(
            "reporte_{$reporte->id}.part.xlsx"
        );

        $disco->assertMissing(
            "reporte_{$reporte->id}.xlsx"
        );
    }

    public function test_revocacion_de_permiso_impide_generar_reporte(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario);

        $usuario->roles()
            ->firstOrFail()
            ->permisos()
            ->detach();

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldNotReceive('generar');

        $job = new GenerarReporteJob($reporte->id);

        try {
            $job->handle($generador);

            $this->fail(
                'El reporte no debería generarse.'
            );
        } catch (RuntimeException $e) {
            $job->failed($e);
        }

        $reporte->refresh();

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->estado
        );

        $this->assertNull($reporte->ruta_archivo);

        Storage::disk(config('reportes.disco'))
            ->assertMissing(
                "reporte_{$reporte->id}.xlsx"
            );
    }

    public function test_usuario_desactivado_no_puede_generar_reporte(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario);

        $usuario->forceFill([
            'estado' => 'inactivo',
        ])->save();

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldNotReceive('generar');

        $job = new GenerarReporteJob($reporte->id);

        try {
            $job->handle($generador);

            $this->fail(
                'El reporte no debería generarse.'
            );
        } catch (RuntimeException $e) {
            $job->failed($e);
        }

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->fresh()->estado
        );
    }
}