<?php

namespace Tests\Feature;

use App\Jobs\GenerarReporteJob;
use App\Models\Reporte;
use App\Services\Reportes\BloqueoReporte;
use App\Services\Reportes\RecuperarReportes;
use App\Services\Reportes\ReporteCartera;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecuperarReportesTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('reportes.disco'));

        config([
            'reportes.margen_recuperacion_segundos' => 300,
            'queue.connections.reportes.retry_after' => 1860,
        ]);

        $this->freezeTime();
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function crearReporte(
        array $atributos = []
    ): Reporte {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = new Reporte(array_merge([
            'usuario_id' => $usuario->id,
            'tipo' => Reporte::TIPO_CARTERA,
            'parametros' => [],
            'estado' => Reporte::PROCESANDO,
            'iniciado_en' => now()->subMinutes(40),
        ], $atributos));

        $reporte->created_at = now()->subMinutes(45);
        $reporte->save();

        return $reporte;
    }

    private function recuperar(): int
    {
        return app(RecuperarReportes::class)
            ->recuperar();
    }

    public function test_recupera_reporte_procesando_interrumpido(): void
    {
        $reporte = $this->crearReporte();

        $this->assertSame(1, $this->recuperar());

        $reporte->refresh();

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->estado
        );

        $this->assertNotNull($reporte->finalizado_en);
        $this->assertNotNull($reporte->error);
        $this->assertNull($reporte->ruta_archivo);
    }

    public function test_no_recupera_reporte_reciente(): void
    {
        $reporte = $this->crearReporte([
            'iniciado_en' => now()->subMinutes(10),
        ]);

        $this->assertSame(0, $this->recuperar());

        $this->assertSame(
            Reporte::PROCESANDO,
            $reporte->fresh()->estado
        );
    }

    public function test_respeta_el_margen_de_recuperacion(): void
    {
        $reporte = $this->crearReporte([
            'iniciado_en' => now()->subMinutes(35),
        ]);

        $this->assertSame(0, $this->recuperar());

        $this->assertSame(
            Reporte::PROCESANDO,
            $reporte->fresh()->estado
        );
    }

    public function test_recupera_al_alcanzar_el_limite(): void
    {
        $reporte = $this->crearReporte([
            'iniciado_en' => now()->subMinutes(36),
        ]);

        $this->assertSame(1, $this->recuperar());

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->fresh()->estado
        );
    }

    public function test_recupera_pendiente_sin_trabajo_en_cola(): void
    {
        $reporte = $this->crearReporte([
            'estado' => Reporte::PENDIENTE,
            'iniciado_en' => null,
        ]);

        $this->assertSame(1, $this->recuperar());

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->fresh()->estado
        );
    }

    public function test_conserva_pendiente_con_trabajo_real_en_cola(): void
    {
        $reporte = $this->crearReporte([
            'estado' => Reporte::PENDIENTE,
            'iniciado_en' => null,
        ]);

        Queue::connection('reportes')->push(
            new GenerarReporteJob($reporte->id),
            '',
            'reportes'
        );

        $this->assertDatabaseHas('jobs', [
            'queue' => 'reportes',
        ]);

        $this->assertSame(0, $this->recuperar());

        $this->assertSame(
            Reporte::PENDIENTE,
            $reporte->fresh()->estado
        );
    }

    public function test_distingue_trabajos_de_distintos_reportes(): void
    {
        $pendiente = $this->crearReporte([
            'estado' => Reporte::PENDIENTE,
            'iniciado_en' => null,
        ]);

        $abandonado = $this->crearReporte([
            'estado' => Reporte::PENDIENTE,
            'iniciado_en' => null,
        ]);

        Queue::connection('reportes')->push(
            new GenerarReporteJob($pendiente->id),
            '',
            'reportes'
        );

        $this->assertSame(1, $this->recuperar());

        $this->assertSame(
            Reporte::PENDIENTE,
            $pendiente->fresh()->estado
        );

        $this->assertSame(
            Reporte::FALLIDO,
            $abandonado->fresh()->estado
        );
    }

    public function test_elimina_archivos_de_reportes_interrumpidos(): void
    {
        $reporte = $this->crearReporte();

        $disco = Storage::disk(config('reportes.disco'));

        $temporal = "reporte_{$reporte->id}.part.xlsx";
        $final = "reporte_{$reporte->id}.xlsx";

        $disco->put($temporal, 'archivo incompleto');
        $disco->put($final, 'archivo no confirmado');

        $this->assertSame(1, $this->recuperar());

        $disco->assertMissing($temporal);
        $disco->assertMissing($final);
    }

    public function test_no_modifica_reportes_completados(): void
    {
        $reporte = $this->crearReporte([
            'estado' => Reporte::COMPLETADO,
            'finalizado_en' => now()->subMinutes(39),
            'expira_en' => now()->addHours(23),
            'nombre_archivo' => 'Cartera.xlsx',
        ]);

        $ruta = "reporte_{$reporte->id}.xlsx";

        Storage::disk(config('reportes.disco'))
            ->put($ruta, 'archivo completo');

        $reporte->update([
            'ruta_archivo' => $ruta,
        ]);

        $this->assertSame(0, $this->recuperar());

        $this->assertSame(
            Reporte::COMPLETADO,
            $reporte->fresh()->estado
        );

        Storage::disk(config('reportes.disco'))
            ->assertExists($ruta);
    }

    public function test_recuperacion_es_idempotente(): void
    {
        $reporte = $this->crearReporte();

        $this->assertSame(1, $this->recuperar());

        $finalizado = $reporte->fresh()->finalizado_en;

        $this->travel(5)->minutes();

        $this->assertSame(0, $this->recuperar());

        $this->assertEquals(
            $finalizado,
            $reporte->fresh()->finalizado_en
        );
    }

    public function test_job_antiguo_no_regenera_reporte_recuperado(): void
    {
        $reporte = $this->crearReporte();

        $this->assertSame(1, $this->recuperar());

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldNotReceive('generar');

        $job = new GenerarReporteJob($reporte->id);

        $job->handle($generador);

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->fresh()->estado
        );

        Storage::disk(config('reportes.disco'))
            ->assertMissing(
                "reporte_{$reporte->id}.xlsx"
            );
    }

    public function test_no_recupera_reporte_con_bloqueo_activo(): void
    {
        $reporte = $this->crearReporte();

        // Crear una segunda conexión real a PostgreSQL.
        $conexionOriginal = config('database.default');

        config([
            'database.connections.pgsql_reportes_test' =>
                config(
                    "database.connections.{$conexionOriginal}"
                ),
        ]);

        $conexion = DB::connection('pgsql_reportes_test');

        try {
            $base = $conexion->selectOne(
                'SELECT current_database() AS nombre'
            );

            $this->assertSame(
                'mora_test',
                $base->nombre
            );

            $resultado = $conexion->selectOne(
                "SELECT pg_try_advisory_lock(
                    hashtextextended(CAST(? AS text), 0)
                ) AS adquirido",
                ["reportes:{$reporte->id}"],
                false
            );

            $this->assertTrue(
                (bool) $resultado->adquirido
            );

            $this->assertSame(0, $this->recuperar());

            $this->assertSame(
                Reporte::PROCESANDO,
                $reporte->fresh()->estado
            );

        } finally {
            DB::purge('pgsql_reportes_test');
        }

        // Al cerrar la conexión, PostgreSQL libera
        // el bloqueo de sesión.
        $this->assertSame(1, $this->recuperar());

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->fresh()->estado
        );
    }

    public function test_job_no_genera_si_otro_proceso_tiene_el_bloqueo(): void
    {
        $reporte = $this->crearReporte([
            'estado' => Reporte::PENDIENTE,
            'iniciado_en' => null,
        ]);

        $bloqueo = $this->mock(BloqueoReporte::class);

        $bloqueo->shouldReceive('adquirir')
            ->once()
            ->with($reporte->id)
            ->andReturn(false);

        $bloqueo->shouldNotReceive('liberar');

        $generador = $this->mock(ReporteCartera::class);

        $generador->shouldNotReceive('generar');

        $job = new GenerarReporteJob($reporte->id);

        $job->handle($generador);

        $this->assertSame(
            Reporte::PENDIENTE,
            $reporte->fresh()->estado
        );
    }

    public function test_comando_recupera_reportes(): void
    {
        $reporte = $this->crearReporte();

        $this->artisan('reportes:recuperar')
            ->expectsOutput(
                'Reportes interrumpidos recuperados: 1.'
            )
            ->assertSuccessful();

        $this->assertSame(
            Reporte::FALLIDO,
            $reporte->fresh()->estado
        );
    }
}