<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\RevisionAccion;
use App\Models\TipoAccion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class GestionesHistorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_historial_exige_autenticacion(): void
    {
        $this->getJson('/api/gestiones')->assertUnauthorized();
        $this->getJson('/api/gestiones/filtros')->assertUnauthorized();
        $this->getJson('/api/gestiones/1')->assertUnauthorized();
    }

    #[Group('AUTH-03')]
    public function test_el_historial_exige_ver_cartera(): void
    {
        $usuario = $this->usuarioCon('ver_auditoria');
        $accion = Accion::factory()->create();

        $this->actingAs($usuario)
            ->getJson('/api/gestiones')
            ->assertForbidden();

        $this->actingAs($usuario)
            ->getJson('/api/gestiones/filtros')
            ->assertForbidden();

        $this->actingAs($usuario)
            ->getJson("/api/gestiones/{$accion->id}")
            ->assertForbidden();
    }

    #[Group('GES-03')]
    public function test_lista_las_gestiones_de_la_mas_reciente_a_la_mas_antigua_con_su_responsable(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        Accion::factory()->enFecha('2026-10-01 10:00:00')->create(['user_id' => $usuario->id]);
        $reciente = Accion::factory()->enFecha('2026-10-05 10:00:00')->create(['user_id' => $usuario->id]);

        $this->actingAs($usuario)
            ->getJson('/api/gestiones')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $reciente->id)
            ->assertJsonPath('data.0.usuario.nombre', 'Usuario de prueba');
    }

    public function test_filtra_por_rango_de_fechas_incluyendo_el_dia_final(): void
    {
        Accion::factory()->enFecha('2026-09-30 23:59:00')->create();
        $accion1 = Accion::factory()->enFecha('2026-10-02 08:00:00')->create();
        $accion2 = Accion::factory()->enFecha('2026-10-04 23:30:00')->create();

        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones?desde=2026-10-01&hasta=2026-10-04')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $accion2->id)
            ->assertJsonPath('data.1.id', $accion1->id);
    }

    public function test_filtra_por_responsable_y_tipo(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $otro = $this->usuarioCon();
        $tipo = TipoAccion::factory()->create();
        $buscada = Accion::factory()->create(['user_id' => $usuario->id, 'tipo_accion_id' => $tipo->id]);
        Accion::factory()->create(['user_id' => $otro->id, 'tipo_accion_id' => $tipo->id]);
        Accion::factory()->create(['user_id' => $usuario->id]);

        $this->actingAs($usuario)
            ->getJson("/api/gestiones?user_id={$usuario->id}&tipo_accion_id={$tipo->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $buscada->id);
    }

    public function test_busca_por_nombre_del_contribuyente(): void
    {
        $accion = Accion::factory()->create();
        $accion->deuda->padron->contribuyente->update(['nombre' => 'Rodríguez Pérez, Ana']);
        Accion::factory()->create();

        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones?q=rodríguez')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $accion->id);
    }

    public function test_la_busqueda_trata_los_comodines_como_texto(): void
    {
        Accion::factory()->count(2)->create();

        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones?q='.urlencode('%'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_busca_por_numero_de_padron(): void
    {
        $accion = Accion::factory()->create();
        $accion->deuda->padron->update(['numero_padron' => '48213']);
        Accion::factory()->create();

        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones?q=4821')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $accion->id)
            ->assertJsonPath('data.0.deuda.numero_padron', '48213');
    }

    public function test_filtra_por_contribuyente(): void
    {
        $accion = Accion::factory()->create();
        Accion::factory()->create();
        $contribuyenteId = $accion->deuda->padron->contribuyente_id;

        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson("/api/gestiones?contribuyente_id={$contribuyenteId}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $accion->id);
    }

    #[Group('GES-03')]
    public function test_el_detalle_muestra_las_revisiones_con_su_autor(): void
    {
        $usuario = $this->usuarioCon('ver_cartera');
        $accion = Accion::factory()->create(['descripcion' => 'Llamada sin respuesta']);
        RevisionAccion::create([
            'accion_id' => $accion->id,
            'user_id' => $usuario->id,
            'fecha_hora' => now(),
            'resultado' => 'OBSERVADA',
            'observacion' => 'Falta el número de contacto',
        ]);

        $this->actingAs($usuario)
            ->getJson("/api/gestiones/{$accion->id}")
            ->assertOk()
            ->assertJsonPath('data.descripcion', 'Llamada sin respuesta')
            ->assertJsonPath('data.revisiones.0.resultado', 'OBSERVADA')
            ->assertJsonPath('data.revisiones.0.observacion', 'Falta el número de contacto')
            ->assertJsonPath('data.revisiones.0.usuario.nombre', 'Usuario de prueba');
    }

    public function test_devuelve_las_opciones_de_los_filtros(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones/filtros')
            ->assertOk()
            ->assertJsonStructure(['usuarios', 'tipos_accion', 'canales', 'estados']);
    }

    public function test_valida_los_parametros(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones?per_page=5')
            ->assertUnprocessable();

        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/gestiones?desde=2026-10-05&hasta=2026-10-01')
            ->assertUnprocessable();
    }
}
