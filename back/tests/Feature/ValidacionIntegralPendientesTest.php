<?php

namespace Tests\Feature;

use App\Events\AvanceSincronizacion;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Jobs\SincronizarPendientes;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\PaginaPendientesSintetica;
use Tests\TestCase;

// Las respuestas HTTP retenidas por los fakes no se acumulan con las otras suites.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ValidacionIntegralPendientesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'sintetico', 'services.institucional.password' => 'sintetico']);
        Http::preventStrayRequests();
        Queue::fake();
        Event::fake([AvanceSincronizacion::class]);
    }

    public function test_ciclo_multipagina_completo_conserva_identidades_evidencia_saldos_y_revisiones(): void
    {
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $servicio = app(EjecucionesSincronizacion::class);
        $escenario = 'inicial';
        // La referencia permite variar la foto, conservando el historial de solicitudes.
        Http::fake(function ($r) use (&$escenario) {
            return Http::response(PaginaPendientesSintetica::crear(1001, (int) $r['page'], (int) $r['per_page'], $escenario));
        });
        $procesar = function () use ($usuario, $servicio): int {
            $id = $servicio->iniciar($usuario)['ejecucion']['id'];
            (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), $servicio);
            $this->assertSame('ok', $servicio->obtener($id)['estado']);

            return $id;
        };
        $procesar();
        $this->assertDatabaseCount('contribuyentes', 1001);
        $this->assertDatabaseCount('deudas', 2002);
        $contactos = DB::table('contactos')->count();
        $procesar();
        $this->assertDatabaseCount('observaciones_institucionales', 4004);
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 2002);
        $escenario = 'cambios';
        $procesar();
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 2022);
        $saldo = DB::table('deudas')->sum('importe_vencido');
        $escenario = 'ausencias';
        $procesar();
        $this->assertSame(20, DB::table('revisiones_pendientes')->where('estado', 'abierta')->count());
        $this->assertSame($saldo, DB::table('deudas')->sum('importe_vencido'));
        $procesar();
        $this->assertDatabaseCount('revisiones_pendientes', 20);
        $escenario = 'cambios';
        $procesar();
        $this->assertSame(20, DB::table('revisiones_pendientes')->where('estado', 'finalizada_reaparicion')->count());
        $this->assertSame(0, DB::table('deudas')->whereNotNull('ausencia_detectada_en')->count());
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 2022);
        $this->assertDatabaseCount('observaciones_institucionales', 11972);
        $this->assertDatabaseCount('deudas', 2002);
        $this->assertDatabaseCount('contactos', $contactos);
        Http::assertSentCount(20);
    }

    public function test_fallo_de_paginacion_no_infiere_ausencias_y_reintento_reutiliza_versiones_confirmadas(): void
    {
        $usuario = $this->usuarioCon('ver_sincronizacion', 'sincronizar');
        $servicio = app(EjecucionesSincronizacion::class);
        $fallar = false;
        Http::fake(function ($r) use (&$fallar) {
            $pagina = PaginaPendientesSintetica::crear(1001, (int) $r['page']);
            if ($fallar && str_contains($r->url(), '/sucive/') && (int) $r['page'] === 2) {
                $pagina['meta']['total'] = 1002;
            }

            return Http::response($pagina);
        });
        $procesar = fn ($id) => (new SincronizarPendientes($id))->handle(app(ImportadorPendientes::class), $servicio);
        $procesar($servicio->iniciar($usuario)['ejecucion']['id']);
        $fallar = true;
        $id = $servicio->iniciar($usuario)['ejecucion']['id'];
        $procesar($id);
        $this->assertSame('error', $servicio->obtener($id)['estado']);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
        $this->assertDatabaseCount('observaciones_institucionales', 4003);
        $fallar = false;
        $nuevo = $servicio->reintentar($id, $usuario)['ejecucion'];
        $this->assertSame(['SUCIVE'], array_keys($nuevo['origenes']));
        $procesar($nuevo['id']);
        $this->assertSame('ok', $servicio->obtener($nuevo['id'])['estado']);
        $this->assertDatabaseCount('observaciones_institucionales', 5004);
        $this->assertDatabaseCount('versiones_pendientes_institucionales', 2002);
        $this->assertDatabaseCount('deudas', 2002);
        Http::assertSentCount(10);
    }
}
