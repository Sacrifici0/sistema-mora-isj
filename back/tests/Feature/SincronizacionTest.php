<?php

namespace Tests\Feature;

use App\Jobs\EjecutarSincronizacion;
use App\Models\ErrorSincronizacion;
use App\Models\Fuente;
use App\Models\Sincronizacion;
use App\Services\Sincronizacion\EjecutorSincronizacion;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\ImportadorDePrueba;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class SincronizacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario',
            'services.institucional.password' => 'secreta',
        ]);
    }

    public function test_la_sincronizacion_exige_sesion(): void
    {
        $this->getJson('/api/sincronizacion/estado')->assertUnauthorized();
        $this->getJson('/api/sincronizacion')->assertUnauthorized();
        $this->postJson('/api/sincronizacion/probar')->assertUnauthorized();
        $this->postJson('/api/sincronizacion/ejecutar')->assertUnauthorized();
    }

    public function test_el_estado_exige_el_permiso_ver_sincronizacion(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'))
            ->getJson('/api/sincronizacion/estado')
            ->assertForbidden();
    }

    public function test_el_historial_y_el_detalle_exigen_ver_sincronizacion(): void
    {
        $fila = Sincronizacion::create(['fecha_inicio' => now(), 'estado' => Sincronizacion::OK]);
        $usuario = $this->usuarioCon('sincronizar');

        $this->actingAs($usuario)->getJson('/api/sincronizacion')->assertForbidden();
        $this->actingAs($usuario)->getJson("/api/sincronizacion/{$fila->id}")->assertForbidden();
    }

    public function test_ejecutar_exige_el_permiso_sincronizar(): void
    {
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->postJson('/api/sincronizacion/ejecutar')
            ->assertForbidden();
    }

    public function test_el_estado_al_principio_no_tiene_ejecuciones(): void
    {
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion/estado')
            ->assertOk()
            ->assertJsonPath('ultima_exitosa', null)
            ->assertJsonPath('ultima_ejecucion', null)
            ->assertJsonPath('en_curso', null)
            ->assertJsonPath('por_endpoint.0.endpoint', 'contribuyentes-geopagos')
            ->assertJsonPath('por_endpoint.0.ultima', null)
            ->assertJsonCount(4, 'por_endpoint');
    }

    public function test_el_estado_muestra_la_corrida_en_curso_y_la_proxima_programada(): void
    {
        config(['sincronizacion.automatica' => true, 'sincronizacion.hora' => '03:00']);
        $ejecucion = '3f0b8f1e-8a4a-4c5e-9a43-1d0c6f8f0a11';
        Sincronizacion::create([
            'ejecucion_id' => $ejecucion, 'tipo' => Sincronizacion::COMPLETA, 'endpoint' => 'facturas/pendientes',
            'estado' => Sincronizacion::EN_CURSO, 'fecha_inicio' => now(), 'cantidad_registros' => 1000,
        ]);

        $respuesta = $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion/estado')
            ->assertOk()
            ->assertJsonPath('en_curso.ejecucion_id', $ejecucion)
            ->assertJsonPath('en_curso.endpoints.0.cantidad_registros', 1000)
            ->assertJsonPath('automatica', true)
            ->assertJsonPath('por_endpoint.1.ultima.estado', Sincronizacion::EN_CURSO);

        $this->assertNotNull($respuesta->json('proxima_programada'));
    }

    #[Group('SIN-01')]
    public function test_ejecutar_encola_la_sincronizacion(): void
    {
        Queue::fake();
        config(['sincronizacion.importadores' => [ImportadorDePrueba::class]]);
        $usuario = $this->usuarioCon('sincronizar');

        $respuesta = $this->actingAs($usuario)
            ->postJson('/api/sincronizacion/ejecutar')
            ->assertStatus(202)
            ->assertJsonPath('message', 'La sincronización comenzó.');

        Queue::assertPushed(EjecutarSincronizacion::class, fn (EjecutarSincronizacion $job) => $job->ejecucionId === $respuesta->json('ejecucion_id')
            && $job->disparo === Sincronizacion::MANUAL
            && $job->userId === $usuario->id);

        $this->assertDatabaseEmpty('auditorias');
    }

    #[Group('SIN-02')]
    public function test_ejecutar_rechaza_si_hay_una_en_curso(): void
    {
        Queue::fake();
        config(['sincronizacion.importadores' => [ImportadorDePrueba::class]]);
        $lock = Cache::lock(EjecutorSincronizacion::LOCK, 60);
        $lock->get();

        try {
            $this->actingAs($this->usuarioCon('sincronizar'))
                ->postJson('/api/sincronizacion/ejecutar')
                ->assertStatus(409)
                ->assertJsonPath('message', 'Ya hay una sincronización en curso.');
        } finally {
            $lock->release();
        }

        Queue::assertNothingPushed();
    }

    public function test_ejecutar_avisa_si_no_hay_importadores(): void
    {
        Queue::fake();
        config(['sincronizacion.importadores' => []]);

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/ejecutar')
            ->assertStatus(422)
            ->assertJsonPath('message', 'No hay importadores configurados todavía.');

        Queue::assertNothingPushed();
    }

    public function test_el_historial_se_filtra_por_estado_tipo_y_fecha(): void
    {
        Sincronizacion::create(['fecha_inicio' => now()->subDays(3), 'estado' => Sincronizacion::OK, 'tipo' => Sincronizacion::PRUEBA]);
        $buscada = Sincronizacion::create(['fecha_inicio' => now(), 'estado' => Sincronizacion::PARCIAL, 'tipo' => Sincronizacion::COMPLETA]);
        Sincronizacion::create(['fecha_inicio' => now(), 'estado' => Sincronizacion::OK, 'tipo' => Sincronizacion::COMPLETA]);

        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion?estado=parcial&tipo=completa&desde='.now()->format('Y-m-d'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $buscada->id);
    }

    #[Group('SIN-03')]
    public function test_el_detalle_incluye_los_errores(): void
    {
        $fila = Sincronizacion::create(['fecha_inicio' => now(), 'estado' => Sincronizacion::PARCIAL, 'tipo' => Sincronizacion::COMPLETA]);
        ErrorSincronizacion::create(['sincronizacion_id' => $fila->id, 'tipo' => ErrorSincronizacion::REGISTRO, 'clave' => '123', 'pagina' => 4, 'mensaje' => 'El importe no puede ser negativo.']);

        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson("/api/sincronizacion/{$fila->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $fila->id)
            ->assertJsonPath('errores.total', 1)
            ->assertJsonPath('errores.data.0.clave', '123')
            ->assertJsonPath('errores.data.0.pagina', 4);
    }

    public function test_la_programacion_diaria_anterior_no_se_reactiva_con_el_panel_mensual(): void
    {
        $evento = collect(app(Schedule::class)->events())
            ->first(fn (Event $e) => str_contains($e->command ?? '', 'sincronizacion:ejecutar'));

        $this->assertNotNull($evento);
        $this->assertSame('0 3 * * *', $evento->expression);
        $this->assertSame('America/Montevideo', $evento->timezone);

        config(['sincronizacion.automatica' => false]);
        $this->assertFalse($evento->filtersPass($this->app));

        config(['sincronizacion.automatica' => true]);
        $this->assertFalse($evento->filtersPass($this->app));
    }

    public function test_probar_registra_la_conexion_exitosa(): void
    {
        Http::fake([
            '*' => Http::response(['data' => [['CM' => 1], ['CM' => 2]], 'meta' => ['total' => 2]], 200),
        ]);

        Fuente::create(['nombre' => 'Geo Tributo', 'tipo' => 'externa']);

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/probar')
            ->assertOk()
            ->assertJsonPath('sincronizacion.estado', 'ok')
            ->assertJsonPath('sincronizacion.origen', 'Geo Tributo')
            ->assertJsonPath('sincronizacion.cantidad_registros', 2)
            ->assertJsonPath('sincronizacion.tipo', 'prueba');

        $this->assertDatabaseHas('sincronizaciones', [
            'estado' => 'ok',
            'cantidad_registros' => 2,
            'endpoint' => 'facturas/pendientes',
        ]);
    }

    #[Group('SIN-03')]
    public function test_probar_registra_el_error_sin_filtrar_el_cuerpo(): void
    {
        Http::fake([
            '*' => Http::response(['message' => 'Credenciales invalidas o ausentes.'], 401),
        ]);

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/probar')
            ->assertStatus(502)
            // 'message' es la clave que lee front/src/shared/api/http.ts
            ->assertJsonPath('message', 'La API institucional respondió con error.');

        $this->assertDatabaseHas('sincronizaciones', [
            'estado' => 'error',
            'detalle_error' => 'HTTP 401',
        ]);

        $this->assertStringNotContainsString(
            'Credenciales',
            (string) Sincronizacion::first()->detalle_error
        );
    }

    public function test_probar_avisa_cuando_falta_configuracion(): void
    {
        config(['services.institucional.password' => null]);

        Http::fake();

        $this->actingAs($this->usuarioCon('sincronizar'))
            ->postJson('/api/sincronizacion/probar')
            ->assertStatus(503);

        $this->assertDatabaseHas('sincronizaciones', [
            'estado' => 'error',
        ]);
    }

    public function test_el_historial_expone_el_origen_guardado_y_tolera_fuente_ausente(): void
    {
        foreach (['Geo Tributo', 'SUCIVE', null] as $indice => $origen) {
            $fuente = $origen ? Fuente::create(['nombre' => $origen, 'tipo' => 'externa']) : null;
            Sincronizacion::create([
                'fuente_id' => $fuente?->id,
                'fecha_inicio' => now()->subMinutes($indice),
                'fecha_fin' => now()->subMinutes($indice),
                'estado' => 'ok',
            ]);
        }

        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion/estado')
            ->assertOk()
            ->assertJsonPath('ultima_exitosa.origen', 'Geo Tributo');

        $this->actingAs($this->usuarioCon('ver_sincronizacion'))
            ->getJson('/api/sincronizacion')
            ->assertOk()
            ->assertJsonPath('data.0.origen', 'Geo Tributo')
            ->assertJsonPath('data.1.origen', 'SUCIVE')
            ->assertJsonPath('data.2.origen', null);
    }
}
