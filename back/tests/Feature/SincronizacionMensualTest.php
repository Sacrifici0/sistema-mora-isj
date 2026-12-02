<?php

namespace Tests\Feature;

use App\Events\AvanceSincronizacion;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Jobs\SincronizarPendientes;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class SincronizacionMensualTest extends TestCase
{
    use RefreshDatabase;

    private mixed $colaReal;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('programacion_mensual')->where('id', 1)->update(['activa' => true]);
        config(['sincronizacion.mensual' => true, 'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        $this->travelTo(CarbonImmutable::parse('2026-11-16 12:00:00', 'America/Montevideo'));
        $this->colaReal = Queue::getFacadeRoot();
        Queue::fake();
        Event::fake([AvanceSincronizacion::class]);
        Http::preventStrayRequests();
    }

    private function programar(): int
    {
        $this->artisan('sincronizacion:mensual')->assertSuccessful();

        return DB::table('ejecuciones_sincronizacion')->orderByDesc('id')->value('id');
    }

    private function pagina(): array
    {
        return ['data' => [], 'meta' => ['total' => 0, 'current_page' => 1, 'per_page' => 1000, 'last_page' => 1, 'has_more' => false]];
    }

    private function procesar(int $id): void
    {
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
    }

    public function test_horario_uruguayo_y_programacion_desactivada(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-01 04:59:00', 'UTC'));
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 0);
        $this->travelTo(CarbonImmutable::parse('2026-11-01 05:00:00', 'UTC'));
        config(['sincronizacion.mensual' => false]);
        DB::table('programacion_mensual')->where('id', 1)->update(['activa' => false]);
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 0);
        config(['sincronizacion.mensual' => true]);
        DB::table('programacion_mensual')->where('id', 1)->update(['activa' => true]);
        $this->programar();
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['periodo' => '2026-11', 'programada_para' => '2026-11-01 05:00:00+00']);
    }

    #[Group('SIN-02')]
    public function test_recupera_solo_mes_actual_y_no_duplica_ni_tras_un_fallo(): void
    {
        $id = $this->programar();
        $this->programar();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
        app(EjecucionesSincronizacion::class)->finalizar($id, 'Fallo simulado.');
        $this->programar();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
        $this->travelTo(now()->addMonths(3));
        $this->programar();
        $this->assertSame(['2026-11', '2027-02'], DB::table('ejecuciones_sincronizacion')->orderBy('id')->pluck('periodo')->all());
        Queue::assertPushed(SincronizarPendientes::class, 2);
    }

    public function test_espera_a_la_manual_y_esta_no_reemplaza_la_mensual(): void
    {
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $manual = app(EjecucionesSincronizacion::class)->iniciar($usuario)['ejecucion']['id'];
        $this->programar();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
        Http::fake(['*' => Http::response($this->pagina())]);
        $this->procesar($manual);
        $mensual = $this->programar();
        $this->assertNotSame($manual, $mensual);
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 2);
        $this->actingAs($usuario)->postJson('/api/sincronizacion/importaciones')->assertStatus(409);
    }

    public function test_mensual_procesa_ambos_sin_usuario_y_registra_identidad_del_sistema(): void
    {
        $id = $this->programar();
        Http::fake(['*' => Http::response($this->pagina())]);
        $this->procesar($id);
        Http::assertSentCount(2);
        $urls = Http::recorded()->map(fn ($par) => $par[0]->url());
        $this->assertStringNotContainsString('/sucive/', $urls[0]);
        $this->assertStringContainsString('/sucive/', $urls[1]);
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'user_id' => null, 'disparo' => 'mensual', 'estado' => 'ok', 'limite_por_origen' => null]);
        $this->assertNotNull(DB::table('ejecuciones_sincronizacion')->where('id', $id)->value('procesamiento_inicio'));
        $this->assertSame(0, DB::table('auditorias')->where('entidad', 'ejecucion_sincronizacion')->where('entidad_id', $id)->count());
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))->getJson('/api/sincronizacion/importaciones')
            ->assertOk()->assertJsonPath('historial.0.responsable', 'Sistema — programación mensual')
            ->assertJsonPath('historial.0.periodo', '2026-11');
        $this->programar();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
    }

    public function test_reintento_manual_solo_del_origen_fallido_y_sin_repetir_periodo(): void
    {
        $id = $this->programar();
        Http::fakeSequence()->push($this->pagina())->push('No autorizado', 401)->push($this->pagina());
        $this->procesar($id);
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'estado' => 'error']);
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $nuevo = $this->actingAs($usuario)->postJson("/api/sincronizacion/importaciones/{$id}/reintentar")
            ->assertStatus(202)->assertJsonCount(1, 'ejecucion.origenes')->assertJsonPath('ejecucion.origenes.SUCIVE.estado', 'pendiente')
            ->assertJsonPath('ejecucion.periodo', '2026-11')->assertJsonPath('ejecucion.reintento_de_id', $id)->json('ejecucion.id');
        $this->postJson("/api/sincronizacion/importaciones/{$id}/reintentar")->assertUnprocessable();
        $this->procesar($nuevo);
        Http::assertSentCount(3);
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $nuevo, 'estado' => 'ok', 'disparo' => 'reintento', 'user_id' => $usuario->id]);
        $this->postJson("/api/sincronizacion/importaciones/{$nuevo}/reintentar")->assertUnprocessable();
        $this->programar();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 2);
    }

    public function test_interrupcion_conserva_origen_completado_y_distingue_si_inicio(): void
    {
        $id = $this->programar();
        DB::table('ejecuciones_sincronizacion')->where('id', $id)->update(['vence_en' => now()->subMinute()]);
        $this->artisan('sincronizacion:recuperar')->assertSuccessful();
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'estado' => 'error', 'procesamiento_inicio' => null]);
        $this->procesar($id);
        Http::assertNothingSent();
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $nuevo = app(EjecucionesSincronizacion::class)->reintentar($id, $usuario)['ejecucion']['id'];
        $servicio = app(EjecucionesSincronizacion::class);
        $servicio->comenzar($nuevo);
        $servicio->avance($nuevo, 'Geo Tributo', ['estado' => 'ok']);
        DB::table('ejecuciones_sincronizacion')->where('id', $nuevo)->update(['vence_en' => now()->subMinute()]);
        $servicio->recuperarInterrumpidas();
        $this->assertNotNull($servicio->obtener($nuevo)['procesamiento_inicio']);
        $reintento = $servicio->reintentar($nuevo, $usuario)['ejecucion'];
        $this->assertSame(['SUCIVE'], array_keys($reintento['origenes']));
        $this->assertSame('ok', $servicio->obtener($nuevo)['origenes']['Geo Tributo']['estado']);
    }

    public function test_reintento_requiere_permisos_y_respeta_ejecucion_activa(): void
    {
        $id = $this->programar();
        app(EjecucionesSincronizacion::class)->finalizar($id, 'Error simulado.');
        $this->postJson("/api/sincronizacion/importaciones/{$id}/reintentar")->assertUnauthorized();
        $this->actingAs($this->usuarioCon('ver_sincronizacion'))->postJson("/api/sincronizacion/importaciones/{$id}/reintentar")->assertForbidden();
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        app(EjecucionesSincronizacion::class)->iniciar($usuario);
        $this->actingAs($usuario)->postJson("/api/sincronizacion/importaciones/{$id}/reintentar")->assertStatus(409);
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 2);
    }

    public function test_reintento_conserva_fecha_limite_y_origenes_de_la_carga_manual(): void
    {
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $id = $this->actingAs($usuario)->postJson('/api/sincronizacion/importaciones', [
            'origenes' => ['Geo Tributo'], 'fecha_desde' => '2026-01-01', 'limite_por_origen' => 1500,
        ])->assertStatus(202)->json('ejecucion.id');
        app(EjecucionesSincronizacion::class)->finalizar($id, 'Interrupción simulada.');
        $this->postJson("/api/sincronizacion/importaciones/{$id}/reintentar")->assertStatus(202)
            ->assertJsonPath('ejecucion.fecha_desde', '2026-01-01')->assertJsonPath('ejecucion.limite_por_origen', 1500)
            ->assertJsonPath('ejecucion.origenes', ['Geo Tributo' => ['estado' => 'pendiente']])
            ->assertJsonPath('ejecucion.reintento_de_id', $id);
    }

    public function test_programacion_diaria_no_se_ejecuta_si_la_mensual_esta_habilitada(): void
    {
        config(['sincronizacion.automatica' => true]);
        $evento = collect(Schedule::events())->first(fn ($e) => str_contains($e->command ?? '', 'sincronizacion:ejecutar'));
        $this->assertNotNull($evento);
        $this->assertFalse($evento->filtersPass($this->app));
        $this->artisan('sincronizacion:ejecutar')->assertSuccessful();
        Queue::assertNothingPushed();
        config(['sincronizacion.mensual' => false]);
        $this->assertFalse($evento->filtersPass($this->app));
    }

    #[Group('E2E-05')]
    public function test_worker_real_ejecuta_la_mensual_y_no_repite_trabajos_duplicados(): void
    {
        Queue::swap($this->colaReal);
        $id = $this->programar();
        $this->assertDatabaseCount('jobs', 1);
        Http::fake(['*' => Http::response($this->pagina())]);
        $this->artisan('queue:work', ['connection' => 'institucional', '--queue' => 'institucional', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'estado' => 'ok']);
        $this->procesar($id);
        Http::assertSentCount(2);
    }

    public function test_unicidad_del_periodo_tambien_se_exige_en_la_base(): void
    {
        $id = $this->programar();
        app(EjecucionesSincronizacion::class)->finalizar($id, 'Error simulado.');
        $fila = (array) DB::table('ejecuciones_sincronizacion')->find($id);
        unset($fila['id']);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => DB::table('ejecuciones_sincronizacion')->insert($fila));
    }

    #[Group('SIN-04')]
    public function test_migracion_conserva_historial_manual_y_sistema_al_revertir(): void
    {
        $id = $this->programar();
        app(EjecucionesSincronizacion::class)->finalizar($id, 'Error simulado.');
        $migracion = require database_path('migrations/2026_11_16_150000_programacion_mensual_pendientes.php');
        $migracion->down();
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'user_id' => null, 'estado' => 'error']);
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $manual = DB::table('ejecuciones_sincronizacion')->insertGetId([
            'user_id' => $usuario->id, 'estado' => 'ok', 'origenes' => '{}', 'mensaje' => 'Histórica', 'fecha_inicio' => now(), 'vence_en' => now(),
        ]);
        $migracion->up();
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $manual, 'user_id' => $usuario->id, 'disparo' => 'manual', 'periodo' => null]);
    }
}
