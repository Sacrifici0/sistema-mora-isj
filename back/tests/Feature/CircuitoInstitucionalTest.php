<?php

namespace Tests\Feature;

use App\Events\AvanceSincronizacion;
use App\Models\Deuda;
use Database\Seeders\ClasificacionesMoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CircuitoInstitucionalTest extends TestCase
{
    use RefreshDatabase;

    private function pagina(array $filas): array
    {
        return ['data' => $filas, 'meta' => ['total' => count($filas), 'current_page' => 1,
            'per_page' => 1000, 'last_page' => 1, 'has_more' => false]];
    }

    private function fila(int $cm, array $cambios = []): array
    {
        return array_replace([
            'CM' => $cm, 'PADTIPO' => 'FAC', 'NUMERO_PADRON' => '000123',
            'PERSONA' => 'Persona de prueba', 'DOCUMENTO' => '1.234.567-3',
            'TRIBUTOS_DEUDA' => '8000,10206', 'ANIOS_DEUDA' => '2025,2026',
            'IMPORTE_DEUDA' => '20.10', 'CONVENIO' => 'NO',
            'DEUDA_DESDE' => '2025-01-01', 'ULTIMO_VENCIMIENTO' => '2026-10-01',
        ], $cambios);
    }

    private function ejecutar(): int
    {
        $id = $this->postJson('/api/sincronizacion/importaciones')->assertStatus(202)->json('ejecucion.id');
        $this->postJson('/api/sincronizacion/importaciones')->assertStatus(409);
        $this->artisan('queue:work', ['connection' => 'institucional', '--queue' => 'institucional',
            '--once' => true, '--tries' => 1])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);

        return $id;
    }

    public function test_circuito_http_cola_cartera_reimportacion_y_fallo_parcial(): void
    {
        $this->seed(ClasificacionesMoraSeeder::class);
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'prueba', 'services.institucional.password' => 'secreto',
            'services.institucional.documentos_ficticios' => true]);
        Http::preventStrayRequests();
        Event::fake([AvanceSincronizacion::class]);
        $usuario = $this->usuarioCon('sincronizar', 'ver_sincronizacion', 'ver_cartera');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $this->actingAs($usuario);
        Http::fakeSequence()
            ->push($this->pagina([$this->fila(1), $this->fila(2)]))
            ->push($this->pagina([$this->fila(1, ['DOCUMENTO' => null, 'MATRICULA' => 'PRUEBA'])]))
            ->push($this->pagina([$this->fila(1, ['IMPORTE_DEUDA' => '30.25', 'TRIBUTOS_DEUDA' => '7502'])]))
            ->push($this->pagina([]))
            ->push('error privado', 500)
            ->push($this->pagina([$this->fila(1, ['MATRICULA' => 'PRUEBA'])]));

        $primera = $this->ejecutar();
        $this->assertDatabaseCount('deudas', 3);
        $this->assertDatabaseCount('padrones', 3);
        $this->assertDatabaseCount('contribuyentes', 1);
        $ids = Deuda::orderBy('id')->pluck('id')->all();
        $primeraDeuda = Deuda::find($ids[0]);
        $primeraDeuda->padron->contribuyente->contactos()->create(['tipo' => 'Email', 'valor' => 'local@example.test', 'principal' => true]);
        $this->getJson('/api/cartera/'.$ids[0])->assertOk()
            ->assertJsonPath('importe_vencido', '20.10')->assertJsonPath('importe_total', null)
            ->assertJsonPath('fecha_primera_vencida', '2025-01-01')
            ->assertJsonCount(2, 'clasificaciones_deudor');
        $this->assertSame(1, DB::table('padrones')->whereNull('contribuyente_id')->count());
        $incidencias = $this->getJson("/api/sincronizacion/importaciones/{$primera}/incidencias")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['version_id', 'datos_json']]]);
        $this->assertSame('PRUEBA', json_decode($incidencias->json('data.0.datos_json'), true)['MATRICULA']);

        $segunda = $this->ejecutar();
        $this->assertSame($ids, Deuda::orderBy('id')->pluck('id')->all());
        $this->getJson('/api/cartera/'.$ids[0])->assertOk()->assertJsonPath('importe_vencido', '30.25')
            ->assertJsonPath('clasificaciones_deudor.0.codigo', 'hogar_estudiantil')->assertJsonCount(1, 'clasificaciones_deudor');
        // Ausencia de una fila o de toda la página no cancela ni borra deudas previas.
        foreach (array_slice($ids, 1) as $id) {
            $this->getJson('/api/cartera/'.$id)->assertOk()->assertJsonPath('importe_vencido', '20.10')->assertJsonPath('estado', 'pendiente');
        }
        // La sección «activas» excluye las deudas ausentes que quedaron en revisión.
        $this->getJson('/api/cartera/resumen')->assertOk()
            ->assertJsonPath('padrones', 1)->assertJsonPath('deuda_vencida', '30.25');
        $this->getJson('/api/cartera/resumen?seccion=en_revision')->assertOk()
            ->assertJsonPath('padrones', 2)->assertJsonPath('deuda_vencida', '40.20');

        $tercera = $this->ejecutar();
        $this->getJson('/api/sincronizacion/importaciones')->assertOk()
            ->assertJsonPath('historial.0.id', $tercera)->assertJsonPath('historial.0.estado', 'error')
            ->assertJsonPath('historial.0.origenes.SUCIVE.estado', 'ok');
        $this->assertDatabaseMissing('padrones', ['contribuyente_id' => null]);
        $this->assertSame($ids, Deuda::orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertDatabaseCount('contactos', 1);
        $this->assertDatabaseHas('contactos', ['valor' => 'local@example.test', 'principal' => true]);
        $this->getJson('/api/cartera/'.$ids[0])->assertOk()->assertJsonPath('importe_vencido', '30.25');
        Http::assertSentCount(6);
        Http::assertSent(fn ($r) => $r['page'] == 1 && $r['per_page'] == 1000);
        foreach ([$primera, $segunda, $tercera] as $id) {
            $versiones = Event::dispatched(AvanceSincronizacion::class)
                ->map(fn ($args) => $args[0]->ejecucion)->where('id', $id)->pluck('version')->all();
            $this->assertSame(range(1, count($versiones)), $versiones);
            $this->assertSame(0, DB::table('auditorias')->where('entidad', 'ejecucion_sincronizacion')->where('entidad_id', $id)->count());
        }
    }
}
