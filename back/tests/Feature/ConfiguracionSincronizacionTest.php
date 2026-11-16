<?php

namespace Tests\Feature;

use App\Events\AvanceSincronizacion;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Jobs\SincronizarPendientes;
use App\Models\Rol;
use App\Models\User;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use App\Services\Sincronizacion\ProgramacionMensual;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ConfiguracionSincronizacionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/configuracion/sincronizacion';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-16 12:00:00', 'America/Montevideo'));
        Queue::fake();
        Event::fake([AvanceSincronizacion::class]);
        Http::preventStrayRequests();
    }

    private function admin(): User
    {
        $usuario = $this->usuarioCon();
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'])->id);
        $this->actingAs($usuario);

        return $usuario;
    }

    private function guardar(array $cambios = [])
    {
        return $this->putJson(self::URL, array_replace(['activa' => true, 'dia' => 1, 'hora' => '02:00',
            'version' => DB::table('programacion_mensual')->value('version')], $cambios));
    }

    public function test_solo_administrador_puede_leer_y_guardar_incluso_con_permisos_de_sincronizacion(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->guardar()->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar', 'ver_sincronizacion', 'administrar_usuarios'));
        $this->getJson(self::URL)->assertForbidden();
        $this->guardar()->assertForbidden();
        $admin = $this->admin();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.zona_horaria', 'America/Montevideo');
        $admin->forceFill(['debe_cambiar_password' => true])->save();
        $this->guardar()->assertForbidden();
    }

    public function test_validaciones_y_conflicto_de_edicion_no_modifican_la_configuracion(): void
    {
        $this->admin();
        foreach ([['dia' => 0], ['dia' => 32], ['hora' => '24:00'], ['hora' => '2:00'], ['hora' => '02:60'], ['activa' => 'si']] as $invalido) {
            $this->guardar($invalido)->assertUnprocessable();
        }
        $this->guardar(['dia' => 15])->assertOk();
        $this->guardar(['dia' => 20, 'version' => 1])->assertStatus(409);
        $this->assertDatabaseHas('programacion_mensual', ['dia' => 15, 'version' => 2]);
    }

    public function test_guardado_auditado_y_scheduler_lee_la_base_sin_reiniciar(): void
    {
        $admin = $this->admin();
        config(['sincronizacion.mensual' => false]);
        $this->guardar(['dia' => 16, 'hora' => '11:00'])->assertOk()->assertJsonPath('data.pendiente', true)
            ->assertJsonPath('data.actualizada_por', $admin->name);
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['periodo' => '2026-11', 'programada_para' => '2026-11-16 14:00:00+00']);
        $auditoria = DB::table('auditorias')->where('accion', 'configurar_sincronizacion')->first();
        $this->assertSame($admin->id, $auditoria->user_id);
        $this->assertSame(16, json_decode($auditoria->valores_despues, true)['dia']);
        $this->assertSame(1, json_decode($auditoria->valores_antes, true)['dia']);
        $this->guardar(['dia' => 16, 'hora' => '11:00'])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame(1, DB::table('auditorias')->where('accion', 'configurar_sincronizacion')->count());
    }

    public function test_meses_cortos_bisiestos_y_siguiente_periodo(): void
    {
        $this->admin();
        $this->guardar(['dia' => 31, 'hora' => '23:45'])->assertOk();
        foreach (['2026-02-01' => '2026-02-28', '2028-02-01' => '2028-02-29', '2026-04-01' => '2026-04-30', '2026-12-01' => '2026-12-31'] as $mes => $esperada) {
            $this->travelTo(CarbonImmutable::parse($mes.' 10:00:00', 'America/Montevideo'));
            $this->getJson(self::URL)->assertOk()->assertJsonPath('data.proxima_ejecucion', $esperada.'T23:45:00-03:00')->assertJsonPath('data.pendiente', false);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:45:00', 'America/Montevideo'));
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.proxima_ejecucion', '2027-01-31T23:45:00-03:00');
    }

    public function test_cambio_de_horario_no_repite_periodo_y_desactivar_no_cancela_la_cola(): void
    {
        $this->admin();
        $this->guardar()->assertOk();
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $id = DB::table('ejecuciones_sincronizacion')->value('id');
        $this->guardar(['hora' => '03:00'])->assertOk()->assertJsonPath('data.proxima_ejecucion', '2026-12-01T03:00:00-03:00');
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->guardar(['activa' => false])->assertOk()->assertJsonPath('data.proxima_ejecucion', null);
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'estado' => 'en_cola']);
        config(['services.institucional.base_url' => 'https://institucional.test', 'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto']);
        Http::fake(['*' => Http::response(['data' => [], 'meta' => ['total' => 0, 'current_page' => 1, 'per_page' => 1000, 'last_page' => 1, 'has_more' => false]])]);
        (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), app(EjecucionesSincronizacion::class));
        $this->assertDatabaseHas('ejecuciones_sincronizacion', ['id' => $id, 'estado' => 'ok']);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.ultima_ejecucion.estado', 'ok');
        $this->travelTo(now()->addMonth());
        config(['sincronizacion.mensual' => true]);
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
        $this->assertTrue(app(ProgramacionMensual::class)->reemplazaDiaria());
    }

    public function test_proxima_pendiente_espera_otra_ejecucion_y_respeta_nuevo_horario(): void
    {
        $admin = $this->admin();
        $this->guardar(['dia' => 20])->assertOk()->assertJsonPath('data.pendiente', false);
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 0);
        $id = app(EjecucionesSincronizacion::class)->iniciar($admin)['ejecucion']['id'];
        $this->guardar(['dia' => 10])->assertOk()->assertJsonPath('data.pendiente', true)->assertJsonPath('data.otra_ejecucion_activa', true);
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 1);
        app(EjecucionesSincronizacion::class)->finalizar($id, 'Interrumpida.');
        $this->artisan('sincronizacion:mensual')->assertSuccessful();
        $this->assertDatabaseCount('ejecuciones_sincronizacion', 2);
    }

    public function test_migracion_conserva_activacion_anterior_y_el_entorno_deja_de_controlarla(): void
    {
        $migracion = require database_path('migrations/2026_11_16_160000_configurar_programacion_mensual.php');
        $migracion->down();
        config(['sincronizacion.mensual' => true]);
        $migracion->up();
        $this->assertDatabaseHas('programacion_mensual', ['id' => 1, 'activa' => true, 'dia' => 1, 'hora' => '02:00']);
        config(['sincronizacion.mensual' => false]);
        $this->assertTrue((bool) app(ProgramacionMensual::class)->configuracion()->activa);
    }
}
