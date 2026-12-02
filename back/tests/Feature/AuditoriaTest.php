<?php

namespace Tests\Feature;

use App\Services\Auditoria\Auditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private function registro(array $datos = []): int
    {
        return DB::table('auditorias')->insertGetId(
            array_merge([
                'fecha_hora' => '2026-10-10 10:00:00',
                'tipo_operacion' => Auditor::CREAR,
                'entidad' => 'tipo_accion',
                'entidad_id' => 1,
                'resultado' => Auditor::EXITOSA,
                'fuente' => 'WEB',
                'valores_despues' => json_encode(['nombre' => 'Carta']),
            ], $datos)
        );
    }

    public function test_la_auditoria_exige_autenticacion(): void
    {
        $this->getJson('/api/auditoria')->assertUnauthorized();
        $this->getJson('/api/auditoria/filtros')->assertUnauthorized();
        $this->getJson('/api/auditoria/1')->assertUnauthorized();
    }

    public function test_la_auditoria_exige_ver_auditoria(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $id = $this->registro();
        $this->actingAs($usuario);
        $this->getJson('/api/auditoria')->assertForbidden();
        $this->getJson('/api/auditoria/filtros')->assertForbidden();
        $this->getJson("/api/auditoria/{$id}")->assertForbidden();
    }

    public function test_lista_de_la_mas_reciente_sin_exponer_los_valores(): void
    {
        $usuario = $this->usuarioCon('ver_auditoria');
        $this->registro(['fecha_hora' => '2026-10-01 10:00:00']);
        $reciente = $this->registro(['fecha_hora' => '2026-10-09 10:00:00', 'user_id' => $usuario->id]);
        $this->actingAs($usuario);
        $response = $this->getJson('/api/auditoria');
        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $reciente)
            ->assertJsonPath('data.0.usuario.nombre', 'Usuario de prueba')
            ->assertJsonMissingPath('data.0.valores_despues');
    }

    public function test_filtra_por_operacion_resultado_y_entidad(): void
    {
        $this->registro();
        $this->registro([
            'tipo_operacion' => Auditor::VALIDAR,
            'entidad' => 'accion',
            'resultado' => Auditor::FALLIDA,
        ]);
        $this->registro([
            'tipo_operacion' => Auditor::VALIDAR,
            'entidad' => 'accion',
        ]);

        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $response = $this->getJson('/api/auditoria?tipo_operacion=VALIDAR&resultado=FALLIDA');
        $response->assertOk()->assertJsonCount(1, 'data');

        $response = $this->getJson('/api/auditoria?entidad=tipo_accion');
        $response->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_no_lista_sesiones_ni_sincronizaciones_anteriores(): void
    {
        $visible = $this->registro();
        foreach (Auditor::OPERACIONES_RETIRADAS as $operacion) {
            $this->registro(['tipo_operacion' => $operacion, 'entidad' => 'sesion']);
        }

        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $this->getJson('/api/auditoria')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible);
    }

    public function test_filtra_por_usuario_y_fechas(): void
    {
        $usuario = $this->usuarioCon('ver_auditoria');
        $id = $this->registro(['user_id' => $usuario->id, 'fecha_hora' => '2026-10-03 23:00:00']);
        $this->registro(['user_id' => $usuario->id, 'fecha_hora' => '2026-10-05 00:00:00']);
        $this->registro(['fecha_hora' => '2026-10-03 12:00:00']);

        $this->actingAs($usuario);
        $response = $this->getJson("/api/auditoria?user_id={$usuario->id}&desde=2026-10-01&hasta=2026-10-03");
        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    }

    public function test_busca_por_accion_usuario_entidad_e_id(): void
    {
        $usuario = $this->usuarioCon('ver_auditoria');
        $usuario->forceFill(['name' => 'Ana Pérez', 'email' => 'ana@imsj.test'])->save();
        $porAccion = $this->registro(['accion' => 'Cambiar contraseña', 'entidad' => 'usuario', 'entidad_id' => 7]);
        $porUsuario = $this->registro(['user_id' => $usuario->id, 'entidad' => 'contactos', 'entidad_id' => 8]);
        $porId = $this->registro(['entidad' => 'muestras', 'entidad_id' => 4321]);
        $this->registro(['entidad' => 'rol', 'entidad_id' => 9]);

        $this->actingAs($usuario);
        $ids = fn (string $q) => collect($this->getJson('/api/auditoria?q='.urlencode($q))->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$porAccion], $ids('CONTRASEÑA'));
        $this->assertSame([$porUsuario], $ids('ana p'));
        $this->assertSame([$porUsuario], $ids('@imsj'));
        $this->assertSame([$porId], $ids('muestr'));
        $this->assertSame([$porId], $ids('432'));
        $this->assertSame([], $ids('100%'));
    }

    public function test_deriva_el_nivel_del_resultado(): void
    {
        $exitosa = $this->registro();
        $fallida = $this->registro(['resultado' => Auditor::FALLIDA]);
        $parcial = $this->registro(['valores_despues' => json_encode(['estado' => 'parcial'])]);
        $conIncidencias = $this->registro(['valores_despues' => json_encode(['incidencias' => ['total cambió']])]);

        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $niveles = collect($this->getJson('/api/auditoria')->assertOk()->json('data'))->pluck('nivel', 'id');

        $this->assertSame('exito', $niveles[$exitosa]);
        $this->assertSame('peligro', $niveles[$fallida]);
        $this->assertSame('advertencia', $niveles[$parcial]);
        $this->assertSame('advertencia', $niveles[$conIncidencias]);
    }

    #[Group('AUD-01')]
    public function test_el_detalle_incluye_los_valores(): void
    {
        $id = $this->registro(['valores_antes' => json_encode(['nombre' => 'Nota'])]);
        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $response = $this->getJson("/api/auditoria/{$id}");
        $response->assertOk()
            ->assertJsonPath('data.valores_antes.nombre', 'Nota')
            ->assertJsonPath('data.valores_despues.nombre', 'Carta')
            ->assertJsonMissingPath('data.ip');
    }

    public function test_un_registro_inexistente_devuelve_404(): void
    {
        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $this->getJson('/api/auditoria/999999')->assertNotFound();
    }

    #[Group('AUD-01')]
    public function test_no_hay_rutas_para_modificar_la_auditoria(): void
    {
        $id = $this->registro();
        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $this->putJson("/api/auditoria/{$id}", [])->assertMethodNotAllowed();
        $this->deleteJson("/api/auditoria/{$id}")->assertMethodNotAllowed();
    }

    public function test_devuelve_las_opciones_de_los_filtros(): void
    {
        $this->actingAs($this->usuarioCon('ver_auditoria'));
        $response = $this->getJson('/api/auditoria/filtros');
        $response->assertOk()
            ->assertJsonStructure(['usuarios', 'entidades', 'tipos_operacion', 'resultados'])
            ->assertJsonPath('resultados', [Auditor::EXITOSA, Auditor::FALLIDA]);
    }
}
