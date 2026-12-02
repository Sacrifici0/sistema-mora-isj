<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\Contacto;
use App\Models\Contribuyente;
use App\Models\Convenio;
use App\Models\Deuda;
use App\Models\Padron;
use App\Models\RangoMora;
use App\Models\Tributo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use App\Models\Fuente;
use Tests\TestCase;

class CarteraTest extends TestCase
{
    use RefreshDatabase;

    private function cargarCartera(): void
    {
        $this->seed(\Database\Seeders\ClasificacionesMoraSeeder::class);
        $tributo = Tributo::factory()->create(['codigo' => 'PU', 'nombre' => 'Patente urbana']);

        $this->deudaDe('Molino del Sur', '48-000001', $tributo, RangoMora::factory()->temprana()->create(), 20, 10000);

        $tardia = RangoMora::factory()->tardia()->create();
        $this->deudaDe('Panaderia Centro', '48-000002', $tributo, $tardia, 500, 250000);
        $this->deudaDe('Taller Norte', '48-000003', $tributo, $tardia, 700, 90000);
    }

    private function deudaDe(string $nombre, string $cm, Tributo $tributo, RangoMora $rango, int $dias, float $importe): Deuda
    {
        $padron = Padron::factory()
            ->for(Contribuyente::factory()->state(['nombre' => $nombre]))
            ->create(['cm' => $cm]);

        return Deuda::factory()->vencida($dias, $importe)->create([
            'padron_id' => $padron->id,
            'tributo_id' => $tributo->id,
            'rango_mora_id' => $rango->id,
        ]);
    }

    public function test_la_cartera_exige_sesion(): void
    {
        $this->getJson('/api/cartera')->assertUnauthorized();
    }

    #[Group('AUTH-03')]
    public function test_la_cartera_exige_el_permiso_ver_cartera(): void
    {
        $this->actingAs($this->usuarioCon('registrar_acciones'));

        $this->getJson('/api/cartera')->assertForbidden();
        $this->getJson('/api/cartera/resumen')->assertForbidden();
    }

    #[Group('CAR-02')]
    public function test_lista_ordenada_por_mora_y_filtra_por_segmento(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $respuesta = $this->getJson('/api/cartera')->assertOk();
        $respuesta->assertJsonCount(3, 'data');
        // orden por defecto: mora descendente
        $this->assertSame(700, $respuesta->json('data.0.dias_mora'));

        $tardia = RangoMora::where('nombre', 'Tardía')->firstOrFail();
        $this->getJson("/api/cartera?rango_mora_id={$tardia->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // busqueda por nombre de contribuyente (ILIKE, insensible a mayusculas)
        $this->getJson('/api/cartera?q=panaderia')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cm', '48-000002');

        // los comodines de LIKE se buscan como texto literal
        $this->getJson('/api/cartera?q='.urlencode('%'))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/cartera?importe_min=100000')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Group('CAR-03')]
    public function test_la_busqueda_numerica_prioriza_el_cm_antes_del_orden_elegido(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $tributo = Tributo::factory()->create();
        $rango = RangoMora::factory()->temprana()->create();
        $this->deudaDe('Otro campo 4822', '3118797', $tributo, $rango, 100, 100);
        $this->deudaDe('Coincidencia parcial', '2544822', $tributo, $rango, 80, 80);
        $this->deudaDe('Primer prefijo', '4822511', $tributo, $rango, 40, 40);
        $this->deudaDe('Segundo prefijo', '4822041', $tributo, $rango, 60, 60);
        $this->deudaDe('Coincidencia exacta', '4822', $tributo, $rango, 20, 20);

        $porMora = $this->getJson('/api/cartera?q=4822')->assertOk()->json('data');
        $this->assertSame(['4822', '4822041', '4822511', '2544822', '3118797'], array_column($porMora, 'cm'));

        $porImporte = $this->getJson('/api/cartera?q=4822&orden=importe&direccion=asc')->assertOk()->json('data');
        $this->assertSame(['4822', '4822511', '4822041', '2544822', '3118797'], array_column($porImporte, 'cm'));
    }

    #[Group('CAR-04')]
    public function test_el_resumen_agrega_por_segmento(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $this->getJson('/api/cartera/resumen')
            ->assertOk()
            ->assertJsonPath('padrones', 3)
            ->assertJsonPath('deuda_vencida', '350000.00')
            ->assertJsonPath('segmentos.1.nombre', 'Tardía')
            ->assertJsonPath('segmentos.1.padrones', 2);
    }

    public function test_la_mora_se_evalua_solo_donde_hace_falta(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $evaluan = function (string $ruta): array {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->getJson($ruta)->assertOk();
            $consultas = array_column(\DB::getQueryLog(), 'query');
            \DB::disableQueryLog();

            return array_values(array_filter($consultas, fn ($sql) => str_contains($sql, 'configuraciones_mora')));
        };

        // Listado: el COUNT y el orden no evalúan reglas; solo la página proyectada.
        $listado = $evaluan('/api/cartera');
        $this->assertCount(1, $listado);
        $this->assertStringContainsString('"deudas"."id" in', $listado[0]);
        // Resumen: una sola pasada para totales y segmentos.
        $this->assertCount(1, $evaluan('/api/cartera/resumen'));
    }

    #[Group('PAG-01')]
    public function test_la_fila_marca_contacto_y_convenio(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        // Solo el primero recibe contacto activo y convenio vigente.
        $conTodo = Deuda::query()->orderBy('id')->firstOrFail();
        $contribuyente = $conTodo->padron->contribuyente;
        Contacto::factory()->principal()->for($contribuyente)->create();
        Convenio::factory()->for($contribuyente)->create();

        $filas = collect($this->getJson('/api/cartera')->assertOk()->json('data'))->keyBy('id');

        $this->assertTrue($filas[$conTodo->id]['tiene_contacto']);
        $this->assertTrue($filas[$conTodo->id]['tiene_convenio']);

        $otra = Deuda::query()->where('id', '!=', $conTodo->id)->firstOrFail();
        $this->assertFalse($filas[$otra->id]['tiene_contacto']);
        $this->assertFalse($filas[$otra->id]['tiene_convenio']);
    }

    #[Group('CAR-02')]
    public function test_filtra_por_presencia_de_contacto(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $conContacto = Deuda::query()->orderBy('id')->firstOrFail();
        Contacto::factory()->for($conContacto->padron->contribuyente)->create();

        $this->getJson('/api/cartera?con_contacto=1')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/cartera?con_contacto=0')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Group('GES-03')]
    public function test_la_fila_expone_la_ultima_gestion(): void
    {
        $this->cargarCartera();
        $this->actingAs($this->usuarioCon('ver_cartera'));

        $deuda = Deuda::query()->orderBy('id')->firstOrFail();
        Accion::factory()->for($deuda)->enFecha('2026-09-01 10:00:00')->create();
        Accion::factory()->for($deuda)->enFecha('2026-10-05 16:30:00')->create();

        $fila = collect($this->getJson('/api/cartera')->assertOk()->json('data'))
            ->firstWhere('id', $deuda->id);

        $this->assertNotNull($fila['ultima_gestion']);
        $this->assertStringStartsWith('2026-10-05', $fila['ultima_gestion']);
        $this->getJson('/api/cartera?con_gestion=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $deuda->id);
        $sinGestion = $this->getJson('/api/cartera?con_gestion=0')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertNotContains($deuda->id, array_column($sinGestion, 'id'));
        $this->getJson('/api/cartera/resumen?con_gestion=1')->assertOk()->assertJsonPath('padrones', 1);
        $this->getJson('/api/cartera/resumen?con_gestion=0')->assertOk()->assertJsonPath('padrones', 2);
    }

    
#[Group('CAR-05')]
public function test_el_detalle_omite_historial_de_mora_sin_borrar_registros(): void
{
    $deuda = Deuda::factory()->create();

    $temprana = RangoMora::factory()->temprana()->create();
    $inicial = RangoMora::factory()->inicial()->create();

    $fechaAnterior = now()->subDays(10);
    $fechaCambio = now()->subDays(2);

    \App\Models\HistorialMora::create([
        'deuda_id' => $deuda->id,
        'rango_mora_id' => $temprana->id,
        'fecha_desde' => $fechaAnterior,
        'fecha_hasta' => $fechaCambio,
        'dias_mora' => 80,
        'motivo' => 'Registro anterior',
    ]);

    \App\Models\HistorialMora::create([
        'deuda_id' => $deuda->id,
        'rango_mora_id' => $inicial->id,
        'fecha_desde' => $fechaCambio,
        'fecha_hasta' => null,
        'dias_mora' => 95,
        'motivo' => 'Cambio de rango',
    ]);

    $this->actingAs($this->usuarioCon('ver_cartera'));

    $this->getJson("/api/cartera/{$deuda->id}")
        ->assertOk()
        ->assertJsonPath('id', $deuda->id)
        ->assertJsonMissingPath('historial_mora');
    $this->assertDatabaseCount('historial_mora', 2);
}

public function test_el_detalle_de_deuda_exige_autenticacion(): void
{
    $deuda = Deuda::factory()->create();

    $this->getJson("/api/cartera/{$deuda->id}")
        ->assertUnauthorized();
}

#[Group('AUTH-03')]
public function test_el_detalle_de_deuda_exige_permiso_ver_cartera(): void
{
    $deuda = Deuda::factory()->create();

    $this->actingAs($this->usuarioCon('registrar_acciones'));

    $this->getJson("/api/cartera/{$deuda->id}")
        ->assertForbidden();
}

    #[Group('CAR-01')]
    public function test_paginacion_sin_omisiones_ni_duplicados(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $tributo = Tributo::factory()->create(['codigo' => 'PU', 'nombre' => 'Patente urbana']);
        $rango = RangoMora::factory()->tardia()->create();
        // Empate total en el campo de orden: solo el desempate por id evita saltos entre páginas.
        $creadas = collect(range(1, 45))
            ->map(fn ($i) => $this->deudaDe("Empate {$i}", sprintf('48-%06d', $i), $tributo, $rango, 400, 1000)->id)
            ->sort()->values()->all();

        $vistas = [];
        $pagina = 1;
        do {
            $respuesta = $this->getJson("/api/cartera?per_page=10&page={$pagina}")->assertOk();
            array_push($vistas, ...array_column($respuesta->json('data'), 'id'));
        } while ($pagina++ < $respuesta->json('meta.last_page'));

        $this->assertSame(45, $respuesta->json('meta.total'));
        $this->assertCount(45, $vistas);
        $this->assertSame($creadas, collect($vistas)->sort()->values()->all());
    }

    #[Group('CAR-02')]
    public function test_filtra_por_tributo_fuente_y_estado(): void
    {
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $rango = RangoMora::factory()->tardia()->create();
        $patente = Tributo::factory()->create(['codigo' => 'PU', 'nombre' => 'Patente urbana']);
        $multas = Tributo::factory()->create(['codigo' => 'MT', 'nombre' => 'Multas de tránsito']);
        $geo = Fuente::factory()->create(['nombre' => 'Geo Tributo']);
        $sucive = Fuente::factory()->create(['nombre' => 'SUCIVE']);

        $buscada = $this->deudaDe('Buscada', '48-000010', $patente, $rango, 400, 1000);
        $buscada->update(['fuente_id' => $geo->id]);
        $this->deudaDe('Otro tributo', '48-000011', $multas, $rango, 400, 1000)->update(['fuente_id' => $geo->id]);
        $this->deudaDe('Otra fuente', '48-000012', $patente, $rango, 400, 1000)->update(['fuente_id' => $sucive->id]);
        $this->deudaDe('Otro estado', '48-000013', $patente, $rango, 400, 1000)->update(['fuente_id' => $geo->id, 'estado' => 'vigente']);

        $ids = fn (string $query) => array_column($this->getJson("/api/cartera?{$query}")->assertOk()->json('data'), 'id');

        $this->assertCount(3, $ids("tributo_id={$patente->id}"));
        $this->assertCount(3, $ids("fuente_id={$geo->id}"));
        $this->assertCount(3, $ids('estado=vencida'));
        $this->assertSame([$buscada->id], $ids("tributo_id={$patente->id}&fuente_id={$geo->id}&estado=vencida"));
    }
}
