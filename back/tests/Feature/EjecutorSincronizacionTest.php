<?php

namespace Tests\Feature;

use App\Models\ErrorSincronizacion;
use App\Models\RegistroOrigen;
use App\Models\Sincronizacion;
use App\Services\Sincronizacion\EjecutorSincronizacion;
use App\Services\Sincronizacion\SincronizacionEnCurso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Fakes\ImportadorDePrueba;
use Tests\TestCase;

class EjecutorSincronizacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario',
            'services.institucional.password' => 'secreta',
            'sincronizacion.importadores' => [ImportadorDePrueba::class],
        ]);
        ImportadorDePrueba::reiniciar();
        Http::preventStrayRequests();
    }

    private function ejecutar(): Sincronizacion
    {
        $id = (string) Str::uuid();
        app(EjecutorSincronizacion::class)->ejecutar($id, Sincronizacion::AUTOMATICO, null);

        return Sincronizacion::where('ejecucion_id', $id)->sole();
    }

    private function pagina(array $filas, bool $hayMas = false): array
    {
        return ['data' => $filas, 'meta' => ['has_more' => $hayMas]];
    }

    public function test_crea_registros_y_no_reaplica_los_que_no_cambiaron(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1, 'IMPORTE' => 100], ['CM' => 2, 'IMPORTE' => 200]]))
            ->push($this->pagina([['CM' => 1, 'IMPORTE' => 100], ['CM' => 2, 'IMPORTE' => 250]]));

        $primera = $this->ejecutar();
        $this->assertSame(Sincronizacion::OK, $primera->estado);
        $this->assertSame(2, $primera->cantidad_registros);
        $this->assertSame(2, $primera->cantidad_creados);
        $this->assertSame(2, RegistroOrigen::count());

        $segunda = $this->ejecutar();
        $this->assertSame(Sincronizacion::OK, $segunda->estado);
        $this->assertSame(1, $segunda->cantidad_sin_cambios);
        $this->assertSame(1, $segunda->cantidad_actualizados);
        $this->assertSame(0, $segunda->cantidad_creados);
        $this->assertSame(3, ImportadorDePrueba::$llamadasAplicar);
        $this->assertSame(2, RegistroOrigen::count());

        $registro1 = RegistroOrigen::where('clave', '1')->sole();
        $registro2 = RegistroOrigen::where('clave', '2')->sole();
        $this->assertSame($segunda->id, $registro1->ultima_sincronizacion_id);
        $this->assertSame($segunda->id, $registro2->ultima_sincronizacion_id);
    }

    public function test_detecta_duplicados_dentro_de_la_misma_corrida(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1], ['CM' => 1]], true))
            ->push($this->pagina([['CM' => 1], ['CM' => 2]]));

        $s = $this->ejecutar();
        $this->assertSame(2, $s->cantidad_duplicados);
        $this->assertSame(2, $s->cantidad_creados);
        $this->assertSame(Sincronizacion::PARCIAL, $s->estado);
        $this->assertSame(2, ErrorSincronizacion::where('sincronizacion_id', $s->id)->where('tipo', 'duplicado')->count());
        $this->assertSame(2, ImportadorDePrueba::$llamadasAplicar);
    }

    public function test_un_registro_invalido_no_corta_la_pagina(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([
                ['CM' => 1, 'IMPORTE' => -5],
                ['CM' => 2, 'IMPORTE' => 10],
                ['CM' => 3, 'FALLA' => true],
            ]));

        $s = $this->ejecutar();
        $this->assertSame(Sincronizacion::PARCIAL, $s->estado);
        $this->assertSame(1, $s->cantidad_creados);
        $this->assertSame(2, $s->cantidad_errores);

        $this->assertDatabaseHas('errores_sincronizacion', [
            'sincronizacion_id' => $s->id,
            'tipo' => 'registro',
            'clave' => '1',
            'mensaje' => 'El importe no puede ser negativo.',
        ]);

        $this->assertDatabaseHas('errores_sincronizacion', [
            'sincronizacion_id' => $s->id,
            'tipo' => 'registro',
            'clave' => '3',
            'mensaje' => 'No se pudo procesar el registro.',
        ]);

        $this->assertSame(0, ErrorSincronizacion::where('mensaje', 'like', '%sensibles%')->count());
    }

    public function test_si_falla_la_segunda_pagina_queda_parcial_y_conserva_la_primera(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1], ['CM' => 2]], true))
            ->push([], 500);

        $s = $this->ejecutar();
        $this->assertSame(Sincronizacion::PARCIAL, $s->estado);
        $this->assertSame(2, $s->cantidad_creados);
        $this->assertSame('HTTP 500', $s->detalle_error);
        $this->assertDatabaseHas('errores_sincronizacion', [
            'sincronizacion_id' => $s->id,
            'tipo' => 'pagina',
            'pagina' => 2,
        ]);
        $this->assertSame(2, RegistroOrigen::count());
    }

    public function test_un_401_no_deja_el_cuerpo_de_la_respuesta()
    {
        Http::fakeSequence()
            ->push(['message' => 'Credenciales invalidas o ausentes.'], 401);

        $s = $this->ejecutar();
        $this->assertSame(Sincronizacion::ERROR, $s->estado);
        $this->assertSame('HTTP 401', $s->detalle_error);
        $this->assertSame(0, ErrorSincronizacion::where('mensaje', 'like', '%Credenciales%')->count());
        $this->assertSame(1, ErrorSincronizacion::where('sincronizacion_id', $s->id)->count());
        $this->assertSame(0, RegistroOrigen::count());
    }

    public function test_marca_ausentes_y_limpia_la_marca_cuando_reaparecen(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1], ['CM' => 2]]))
            ->push($this->pagina([['CM' => 1]]))
            ->push($this->pagina([['CM' => 1], ['CM' => 2]]));

        $this->ejecutar();
        $segunda = $this->ejecutar();
        $this->assertSame(1, $segunda->cantidad_ausentes);
        $this->assertNotNull(RegistroOrigen::where('clave', '2')->value('ausente_desde'));
        $this->assertNull(RegistroOrigen::where('clave', '1')->value('ausente_desde'));
        $this->assertSame(2, RegistroOrigen::count());

        $tercera = $this->ejecutar();
        $this->assertSame(0, $tercera->cantidad_ausentes);
        $this->assertNull(RegistroOrigen::where('clave', '2')->value('ausente_desde'));
    }

    public function test_no_marca_ausentes_si_el_recorrido_quedo_incompleto(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1], ['CM' => 2]]))
            ->push($this->pagina([['CM' => 1]], true))
            ->push([], 500);

        $this->ejecutar();
        $segunda = $this->ejecutar();
        $this->assertSame(0, $segunda->cantidad_ausentes);
        $this->assertNull(RegistroOrigen::where('clave', '2')->value('ausente_desde'));
    }

    public function test_marca_como_interrumpida_una_corrida_huerfana(): void
    {
        $huerfana = Sincronizacion::create([
            'ejecucion_id' => (string) Str::uuid(),
            'tipo' => Sincronizacion::COMPLETA,
            'disparo' => Sincronizacion::MANUAL,
            'endpoint' => 'facturas/pendientes',
            'estado' => Sincronizacion::EN_CURSO,
            'fecha_inicio' => now()->subHours(5),
        ]);

        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1]]));

        $this->ejecutar();
        $huerfana = $huerfana->fresh();
        $this->assertSame(Sincronizacion::INTERRUMPIDA, $huerfana->estado);
        $this->assertNotNull($huerfana->fecha_fin);
    }

    public function test_rechaza_una_ejecucion_concurrente(): void
    {
        $lock = Cache::lock(EjecutorSincronizacion::LOCK, 60);
        $lock->get();

        try {
            $this->expectException(SincronizacionEnCurso::class);
            app(EjecutorSincronizacion::class)->ejecutar((string) Str::uuid(), Sincronizacion::MANUAL, null);
        } finally {
            $lock->release();
        }
    }

    public function test_audita_cada_endpoint(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([['CM' => 1]]));

        $s = $this->ejecutar();
        $this->assertDatabaseHas('auditorias', [
            'tipo_operacion' => 'SINCRONIZAR',
            'entidad' => 'sincronizacion',
            'entidad_id' => $s->id,
            'accion' => 'ejecutar',
            'resultado' => 'EXITOSA',
        ]);
    }
}
