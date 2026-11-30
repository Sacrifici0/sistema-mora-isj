<?php

namespace Tests\Feature;

use App\Jobs\GenerarReporteJob;
use App\Models\Reporte;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        Storage::fake(config('reportes.disco'));
    }

    private function solicitud(array $parametros = []): array
    {
        return [
            'tipo' => Reporte::TIPO_CARTERA,
            'parametros' => $parametros,
        ];
    }

    private function crearReporte(
        User $usuario,
        array $atributos = []
    ): Reporte {
        return Reporte::query()->create(array_merge([
            'usuario_id' => $usuario->id,
            'tipo' => Reporte::TIPO_CARTERA,
            'parametros' => [],
            'estado' => Reporte::PENDIENTE,
        ], $atributos));
    }

    public function test_exige_autenticacion(): void
    {
        $this->getJson('/api/reportes')
            ->assertUnauthorized();

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function test_usuario_con_ver_cartera_puede_exportar_sin_permiso_exportar(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $this->assertFalse(
            $usuario->tienePermiso('exportar')
        );

        $this->actingAs($usuario);

        $respuesta = $this->postJson(
            '/api/reportes',
            $this->solicitud()
        )->assertStatus(202);

        $respuesta
            ->assertJsonPath('usuario_id', $usuario->id)
            ->assertJsonPath('tipo', Reporte::TIPO_CARTERA)
            ->assertJsonPath('estado', Reporte::PENDIENTE)
            ->assertJsonMissingPath('ruta_archivo');

        $id = $respuesta->json('id');

        $this->assertDatabaseHas('reportes', [
            'id' => $id,
            'usuario_id' => $usuario->id,
            'estado' => Reporte::PENDIENTE,
        ]);

        Queue::assertPushedOn(
            'reportes',
            GenerarReporteJob::class,
            fn ($job) => $job->reporteId === $id
                && $job->connection === 'reportes'
        );
    }

    public function test_usuario_con_ambos_permisos_puede_exportar(): void
    {
        $this->actingAs(
            $this->usuarioCon('ver_cartera', 'exportar')
        );

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertStatus(202);
    }

    public function test_permiso_exportar_no_reemplaza_ver_cartera(): void
    {
        $this->actingAs(
            $this->usuarioCon('exportar')
        );

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertForbidden();

        Queue::assertNothingPushed();

        $this->assertDatabaseCount('reportes', 0);
    }

    public function test_usuario_sin_permisos_no_puede_exportar(): void
    {
        $this->actingAs($this->usuarioCon());

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_usuario_desactivado_no_puede_exportar(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $usuario->forceFill([
            'estado' => 'inactivo',
        ])->save();

        $this->actingAs($usuario);

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertForbidden()
            ->assertJsonPath('codigo', 'SESION_REVOCADA');

        Queue::assertNothingPushed();
    }

    public function test_cambio_de_password_obligatorio_impide_exportar(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $usuario->forceFill([
            'debe_cambiar_password' => true,
        ])->save();

        $this->actingAs($usuario);

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertForbidden()
            ->assertJsonPath(
                'codigo',
                'CAMBIO_PASSWORD_OBLIGATORIO'
            );

        Queue::assertNothingPushed();
    }

    public function test_conserva_los_filtros_solicitados(): void
    {
        $this->actingAs(
            $this->usuarioCon('ver_cartera')
        );

        $filtros = [
            'q' => '1001',
            'seccion' => 'activas',
            'convenio_informado' => 'SI',
            'importe_min' => 1000,
        ];

        $respuesta = $this->postJson(
            '/api/reportes',
            $this->solicitud($filtros)
        )->assertStatus(202);

        $reporte = Reporte::findOrFail(
            $respuesta->json('id')
        );

        $this->assertEquals(
            $filtros,
            $reporte->parametros
        );
    }

    public function test_rechaza_filtros_invalidos(): void
    {
        $this->actingAs(
            $this->usuarioCon('ver_cartera')
        );

        $this->postJson('/api/reportes', $this->solicitud([
            'seccion' => 'incorrecta',
            'importe_min' => -100,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'parametros.seccion',
                'parametros.importe_min',
            ]);

        Queue::assertNothingPushed();
    }

    public function test_rechaza_parametros_de_paginacion(): void
    {
        $this->actingAs(
            $this->usuarioCon('ver_cartera')
        );

        $this->postJson('/api/reportes', $this->solicitud([
            'per_page' => 25,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parametros');

        Queue::assertNothingPushed();
    }

    public function test_rechaza_tipos_no_implementados(): void
    {
        $this->actingAs(
            $this->usuarioCon('ver_cartera', 'exportar')
        );

        $this->postJson('/api/reportes', [
            'tipo' => Reporte::TIPO_GESTIONES,
            'parametros' => [],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tipo');

        Queue::assertNothingPushed();
    }

    public function test_no_permite_dos_reportes_simultaneos_del_mismo_usuario(): void
    {
        $this->actingAs(
            $this->usuarioCon('ver_cartera')
        );

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertStatus(202);

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reporte');

        Queue::assertPushed(GenerarReporteJob::class, 1);

        $this->assertDatabaseCount('reportes', 1);
    }

    public function test_distintos_usuarios_pueden_solicitar_reportes(): void
    {
        $primero = $this->usuarioCon('ver_cartera');
        $segundo = $this->usuarioCon('ver_cartera');

        $this->actingAs($primero);

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertStatus(202);

        $this->actingAs($segundo);

        $this->postJson('/api/reportes', $this->solicitud())
            ->assertStatus(202);

        Queue::assertPushed(GenerarReporteJob::class, 2);

        $this->assertDatabaseCount('reportes', 2);
    }

    public function test_listado_solo_muestra_reportes_propios(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $otro = $this->usuarioCon('ver_cartera');

        $propio = $this->crearReporte($usuario);

        $this->crearReporte($otro);

        $this->actingAs($usuario);

        $this->getJson('/api/reportes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $propio->id)
            ->assertJsonMissingPath('data.0.ruta_archivo');
    }

    public function test_no_permite_consultar_ni_descargar_reportes_ajenos(): void
    {
        $propietario = $this->usuarioCon('ver_cartera');
        $otro = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($propietario);

        $this->actingAs($otro);

        $this->getJson("/api/reportes/{$reporte->id}")
            ->assertNotFound();

        $this->getJson("/api/reportes/{$reporte->id}/descargar")
            ->assertNotFound();
    }

    public function test_propietario_puede_consultar_su_reporte(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario);

        $this->actingAs($usuario);

        $this->getJson("/api/reportes/{$reporte->id}")
            ->assertOk()
            ->assertJsonPath('id', $reporte->id)
            ->assertJsonPath('estado', Reporte::PENDIENTE)
            ->assertJsonMissingPath('ruta_archivo');
    }

    public function test_no_permite_descargar_reporte_pendiente(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario);

        $this->actingAs($usuario);

        $this->getJson("/api/reportes/{$reporte->id}/descargar")
            ->assertStatus(409);
    }

    public function test_no_permite_descargar_reporte_vencido(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario, [
            'estado' => Reporte::COMPLETADO,
            'nombre_archivo' => 'Cartera.xlsx',
            'ruta_archivo' => 'vencido.xlsx',
            'expira_en' => now()->subMinute(),
        ]);

        Storage::disk(config('reportes.disco'))
            ->put('vencido.xlsx', 'archivo de prueba');

        $this->actingAs($usuario);

        $this->getJson("/api/reportes/{$reporte->id}/descargar")
            ->assertStatus(410);
    }

    public function test_no_permite_descargar_si_el_archivo_no_existe(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario, [
            'estado' => Reporte::COMPLETADO,
            'nombre_archivo' => 'Cartera.xlsx',
            'ruta_archivo' => 'inexistente.xlsx',
            'expira_en' => now()->addHour(),
        ]);

        $this->actingAs($usuario);

        $this->getJson("/api/reportes/{$reporte->id}/descargar")
            ->assertStatus(410);
    }

    public function test_propietario_puede_descargar_reporte_disponible(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario, [
            'estado' => Reporte::COMPLETADO,
            'nombre_archivo' => 'Cartera.xlsx',
            'ruta_archivo' => 'disponible.xlsx',
            'expira_en' => now()->addHour(),
        ]);

        Storage::disk(config('reportes.disco'))
            ->put('disponible.xlsx', 'archivo de prueba');

        $this->actingAs($usuario);

        $this->get("/api/reportes/{$reporte->id}/descargar")
            ->assertOk()
            ->assertDownload('Cartera.xlsx')
            ->assertHeader(
                'Content-Type',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
    }

    public function test_revocar_permiso_impide_acceder_a_reportes_anteriores(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');

        $reporte = $this->crearReporte($usuario);

        $this->actingAs($usuario);

        $this->getJson("/api/reportes/{$reporte->id}")
            ->assertOk();

        $usuario->roles()
            ->firstOrFail()
            ->permisos()
            ->detach();

        $this->getJson("/api/reportes/{$reporte->id}")
            ->assertForbidden();

        $this->getJson("/api/reportes/{$reporte->id}/descargar")
            ->assertForbidden();

        $this->getJson('/api/reportes')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}