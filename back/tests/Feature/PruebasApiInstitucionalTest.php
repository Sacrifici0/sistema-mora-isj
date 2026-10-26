<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PruebasApiInstitucionalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario-secreto',
            'services.institucional.password' => 'clave-secreta',
        ]);
        Http::preventStrayRequests();
    }

    private function administrador(): User
    {
        $usuario = $this->usuarioCon('sincronizar');
        $usuario->forceFill(['estado' => 'activo'])->save();
        $usuario->roles()->syncWithoutDetaching([Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'])->id]);

        return $usuario;
    }

    public function test_listado_geopagos_devuelve_una_pagina_y_no_importa_datos(): void
    {
        $meta = ['total' => 3, 'current_page' => 2, 'per_page' => 2, 'last_page' => 2, 'has_more' => false];
        Http::fake(['*' => Http::response(['data' => [['CM' => 1001, 'NUMERO_PADRON' => 100001, 'NOMBRE_PERSONAS' => 'Persona ficticia', 'EMAIL_PERSONAS' => '', 'NOMBRE_GEOPAGOS' => null]], 'meta' => $meta])]);
        $respuesta = $this->actingAs($this->administrador())
            ->getJson('/api/pruebas-api/contribuyentes-geopagos?page=2&per_page=2&nombre=Persona&endpoint=https://otro.test')
            ->assertOk()->assertJsonPath('data.0.CM', 1001)->assertJsonPath('data.0.EMAIL_PERSONAS', '')
            ->assertJsonPath('data.0.NOMBRE_GEOPAGOS', null)->assertJsonPath('meta', $meta)
            ->assertJsonStructure(['fecha', 'origen']);
        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://institucional.test/api/v1/utec/contribuyentes-geopagos')
            && $r['page'] == 2 && $r['per_page'] == 2 && $r['nombre'] === 'Persona' && $r['include_total'] === 'true'
            && ! isset($r['endpoint']));
        foreach (['contribuyentes', 'padrones', 'deudas', 'sincronizaciones'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
    }

    public function test_listado_geopagos_exige_sesion_permiso_y_administrador_activo(): void
    {
        $ruta = '/api/pruebas-api/contribuyentes-geopagos';
        $this->getJson($ruta)->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar'))->getJson($ruta)->assertForbidden();
        $sinPermiso = $this->usuarioCon('ver_cartera');
        $sinPermiso->roles()->attach(Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'])->id);
        $this->actingAs($sinPermiso)->getJson($ruta)->assertForbidden();
        $inactivo = $this->administrador();
        $inactivo->update(['estado' => 'inactivo']);
        $this->actingAs($inactivo)->getJson($ruta)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_listado_geopagos_valida_paginacion_y_filtros(): void
    {
        $this->actingAs($this->administrador())
            ->getJson('/api/pruebas-api/contribuyentes-geopagos?page=0&per_page=1001&cm=abc&nombre[]=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'cm', 'nombre']);
        Http::assertNothingSent();
    }

    public function test_listado_geopagos_distingue_vacio_de_respuesta_invalida(): void
    {
        $meta = ['total' => 0, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false];
        Http::fakeSequence()->push(['data' => [], 'meta' => $meta])
            ->push(['data' => []])
            ->push(['data' => [['NOMBRE_PERSONAS' => 'Sin CM']], 'meta' => $meta])
            ->push('<html>Información interna</html>');
        $this->actingAs($this->administrador());
        $this->getJson('/api/pruebas-api/contribuyentes-geopagos')->assertOk()->assertJsonCount(0, 'data');
        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/pruebas-api/contribuyentes-geopagos')->assertStatus(502)
                ->assertJsonPath('message', 'El servicio institucional respondió con una página de formato inesperado.');
        }
    }

    public function test_listado_geopagos_no_expone_errores_externos(): void
    {
        Http::fake(['*' => Http::response(['message' => 'clave-secreta y traza interna'], 401)]);
        $respuesta = $this->actingAs($this->administrador())->getJson('/api/pruebas-api/contribuyentes-geopagos')
            ->assertStatus(502)->assertJsonPath('message', 'El servicio institucional respondió con error (HTTP 401).');
        $this->assertStringNotContainsString('clave-secreta', $respuesta->getContent());
    }

    public function test_listado_sucive_conserva_procedencia_y_envia_solo_filtros_admitidos(): void
    {
        $fila = ['CM' => 7664543, 'MATRICULA' => '', 'NOMBRE_PERSONAS' => null,
            'ORIGEN_DATOS_PERSONALES' => 'CONVENIO', 'CM_CONVENIO_DATOS_PERSONALES' => 7664543];
        $meta = ['total' => 1, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false];
        Http::fake(['*' => Http::response(['data' => [$fila], 'meta' => $meta])]);
        $filtros = ['cm' => '7664543', 'numero_padron' => '00123', 'nombre' => 'Ana Pérez',
            'localidad' => 'San José', 'tipo_padron' => 'VAR', 'matricula' => 'ABC123', 'origen' => 'GeoPagos'];
        $this->actingAs($this->administrador())
            ->getJson('/api/pruebas-api/contribuyentes-sucive?'.http_build_query($filtros))
            ->assertOk()->assertJsonPath('origen', 'SUCIVE')->assertJsonPath('data.0', $fila);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://institucional.test/api/v1/utec/sucive/contribuyentes')
            && $r['cm'] === '7664543' && $r['numero_padron'] === '00123' && $r['nombre'] === 'Ana Pérez'
            && $r['localidad'] === 'San José' && $r['tipo_padron'] === 'VAR' && $r['matricula'] === 'ABC123'
            && ! isset($r['origen']));
        foreach (['contribuyentes', 'padrones', 'deudas', 'sincronizaciones'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
    }

    public function test_matricula_solo_se_admite_en_sucive_y_se_validan_los_filtros(): void
    {
        $this->actingAs($this->administrador());
        $this->getJson('/api/pruebas-api/contribuyentes-geopagos?matricula=ABC')->assertUnprocessable()->assertJsonValidationErrors('matricula');
        $this->getJson('/api/pruebas-api/contribuyentes-sucive?matricula[]=ABC&localidad[]=x')->assertUnprocessable()
            ->assertJsonValidationErrors(['matricula', 'localidad']);
        Http::assertNothingSent();
    }

    public function test_listado_sucive_exige_los_mismos_permisos(): void
    {
        $ruta = '/api/pruebas-api/contribuyentes-sucive';
        $this->getJson($ruta)->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar'))->getJson($ruta)->assertForbidden();
        $usuario = $this->administrador();
        $usuario->update(['estado' => 'inactivo']);
        $this->actingAs($usuario)->getJson($ruta)->assertForbidden();
        Http::assertNothingSent();
    }

    public static function origenesPendientes(): array
    {
        return [['geopagos', 'GeoPagos', 'facturas/pendientes'], ['sucive', 'SUCIVE', 'sucive/facturas/pendientes']];
    }

    #[DataProvider('origenesPendientes')]
    public function test_canceladas_preserva_cobros_y_envia_periodo_y_filtros(string $sufijo, string $origen): void
    {
        $filas = [
            ['CM' => 1001, 'NUMERO_PADRON' => '00123', 'NUMERO_COBRO' => $sufijo === 'sucive' ? '0066657657' : 728024,
                'FECHA_COBRO' => $sufijo === 'sucive' ? '2026-03-28' : '2026-03-28 14:30:00',
                'IMPORTE_TOTAL' => '1343.0000', 'PERSONA' => null, 'DOCUMENTO' => null,
                'ORIGEN_DATOS_PERSONALES' => 'CONVENIO', 'CM_CONVENIO_DATOS_PERSONALES' => 1001],
            ['CM' => 1002, 'NUMERO_COBRO' => '9007199254740993', 'FECHA_COBRO' => '2026-03-28', 'IMPORTE_TOTAL' => null],
            ['CM' => 1003, 'NUMERO_COBRO' => '3', 'FECHA_COBRO' => '2026-03-28', 'IMPORTE_TOTAL' => '-0.01'],
        ];
        Http::fake(['*' => Http::response(['data' => $filas, 'meta' => ['total' => 28, 'current_page' => 2, 'per_page' => 25, 'last_page' => 2, 'has_more' => false]])]);
        $parametros = ['page' => 2, 'fecha_desde' => '2026-03-22', 'fecha_hasta' => '2026-03-29', 'cm' => '1001',
            'documento' => '00123', 'numero_cobro' => '0066657657'];
        if ($sufijo === 'sucive') $parametros['matricula'] = 'ABC123';
        $this->actingAs($this->administrador())->getJson("/api/pruebas-api/canceladas-{$sufijo}?".http_build_query($parametros))
            ->assertOk()->assertJsonPath('consulta', 'canceladas')->assertJsonPath('origen', $origen)->assertJsonPath('data', $filas);
        $endpoint = $sufijo === 'sucive' ? 'sucive/facturas/canceladas' : 'facturas/canceladas';
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://institucional.test/api/v1/utec/'.$endpoint)
            && $r['fecha_desde'] === '2026-03-22' && $r['fecha_hasta'] === '2026-03-29'
            && $r['numero_cobro'] === '0066657657' && $r['documento'] === '00123' && $r['page'] == 2
            && ($sufijo !== 'sucive' || $r['matricula'] === 'ABC123'));
        foreach (['contribuyentes', 'padrones', 'deudas', 'pagos_informados', 'sincronizaciones'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
    }

    #[DataProvider('origenesPendientes')]
    public function test_canceladas_valida_fechas_y_permisos_antes_de_consultar(string $sufijo): void
    {
        $ruta = "/api/pruebas-api/canceladas-{$sufijo}";
        $this->getJson($ruta)->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar'))->getJson($ruta)->assertForbidden();
        $this->actingAs($this->administrador())->getJson($ruta)->assertUnprocessable()->assertJsonValidationErrors(['fecha_desde', 'fecha_hasta']);
        foreach (['2026-03-22', '2026-03-21', '2026-02-30'] as $hasta) {
            $this->getJson($ruta.'?fecha_desde=2026-03-22&fecha_hasta='.$hasta)->assertUnprocessable()->assertJsonValidationErrors('fecha_hasta');
        }
        $this->getJson($ruta.'?fecha_desde=2026-03-22&fecha_hasta=2026-03-29&convenio=SI&numero_cobro[]=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['convenio', 'numero_cobro']);
        Http::assertNothingSent();
    }

    public function test_filtros_de_cobros_no_se_admiten_en_otras_consultas(): void
    {
        $this->actingAs($this->administrador());
        foreach (['contribuyentes', 'pendientes'] as $consulta) {
            $this->getJson("/api/pruebas-api/{$consulta}-geopagos?fecha_desde=2026-03-22&fecha_hasta=2026-03-29&numero_cobro=12")
                ->assertUnprocessable()->assertJsonValidationErrors(['fecha_desde', 'fecha_hasta', 'numero_cobro']);
        }
        Http::assertNothingSent();
    }

    public function test_canceladas_distingue_vacio_de_cobro_incompleto(): void
    {
        $meta = ['total' => 0, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false];
        Http::fakeSequence()->push(['data' => [], 'meta' => $meta])
            ->push(['data' => [['CM' => 1, 'IMPORTE_TOTAL' => '2.00']], 'meta' => [...$meta, 'total' => 1]]);
        $this->actingAs($this->administrador());
        $ruta = '/api/pruebas-api/canceladas-sucive?fecha_desde=2026-03-22&fecha_hasta=2026-03-29';
        $this->getJson($ruta)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($ruta)->assertStatus(502)->assertJsonPath('message', 'El servicio institucional respondió con una página de formato inesperado.');
    }

    #[DataProvider('origenesPendientes')]
    public function test_pendientes_filtra_y_conserva_importes_nulos_y_datos_del_padron(string $sufijo, string $origen, string $endpoint): void
    {
        $filas = [
            ['CM' => 1001, 'NUMERO_PADRON' => '00123', 'DOCUMENTO' => '0090021869', 'PERSONA' => 'Persona ficticia',
                'IMPORTE_DEUDA' => '14018.55', 'DEUDA_DESDE' => '2025-09-05', 'ULTIMO_VENCIMIENTO' => '2026-10-08',
                'TRIBUTOS_DEUDA' => '201, 2401', 'ANIOS_DEUDA' => '2025, 2026', 'CONVENIO' => 'NO'],
            ['CM' => 1002, 'PERSONA' => null, 'DOCUMENTO' => null, 'IMPORTE_DEUDA' => null],
            ['CM' => 1003, 'IMPORTE_DEUDA' => '-0.0100'],
        ];
        Http::fake(['*' => Http::response(['data' => $filas, 'meta' => ['total' => 28, 'current_page' => 2, 'per_page' => 25, 'last_page' => 2, 'has_more' => false]])]);
        $this->actingAs($this->administrador())
            ->getJson("/api/pruebas-api/pendientes-{$sufijo}?page=2&cm=1001&documento=0090021869&convenio=NO&consulta=contribuyentes")
            ->assertOk()->assertJsonPath('origen', $origen)->assertJsonPath('consulta', 'pendientes')
            ->assertJsonPath('data', $filas)->assertJsonPath('meta.current_page', 2);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://institucional.test/api/v1/utec/'.$endpoint)
            && $r['cm'] === '1001' && $r['documento'] === '0090021869' && $r['convenio'] === 'NO'
            && $r['page'] == 2 && ! isset($r['consulta']));
        foreach (['contribuyentes', 'padrones', 'deudas', 'sincronizaciones'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
    }

    #[DataProvider('origenesPendientes')]
    public function test_pendientes_rechaza_filtros_invalidos_y_exige_autorizacion(string $sufijo): void
    {
        $ruta = "/api/pruebas-api/pendientes-{$sufijo}";
        $this->getJson($ruta)->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar'))->getJson($ruta)->assertForbidden();
        $this->actingAs($this->administrador())->getJson($ruta.'?convenio=talvez&documento[]=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['convenio', 'documento']);
        Http::assertNothingSent();
    }

    public function test_filtros_de_pendientes_no_se_envian_a_contribuyentes(): void
    {
        $this->actingAs($this->administrador())->getJson('/api/pruebas-api/contribuyentes-geopagos?documento=123&convenio=SI')
            ->assertUnprocessable()->assertJsonValidationErrors(['documento', 'convenio']);
        Http::assertNothingSent();
    }

    public function test_pendientes_rechaza_importes_invalidos_sin_exponer_la_respuesta(): void
    {
        Http::fakeSequence()->push(['data' => [['CM' => 1, 'IMPORTE_DEUDA' => 'no es un importe']],
            'meta' => ['total' => 1, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false]])
            ->push(['data' => [['CM' => 1]], 'meta' => ['total' => 1, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false]]);
        $this->actingAs($this->administrador());
        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/pruebas-api/pendientes-sucive')->assertStatus(502)
                ->assertJsonPath('message', 'El servicio institucional respondió con una página de formato inesperado.');
        }
    }

    public function test_exige_sesion_y_rol_administrador_ademas_del_permiso(): void
    {
        $this->getJson('/api/pruebas-api/configuracion')->assertUnauthorized();
        $this->actingAs($this->usuarioCon('sincronizar'));
        $this->getJson('/api/pruebas-api/configuracion')->assertForbidden();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $this->getJson('/api/pruebas-api/configuracion')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_configuracion_devuelve_solo_el_limite_sin_consultar_el_servicio(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['services.institucional.consultas_por_minuto' => 30]);
        $this->actingAs($this->administrador())->getJson('/api/pruebas-api/configuracion')
            ->assertOk()->assertExactJson(['consultas_por_minuto' => 30]);
        Http::assertNothingSent();
    }

    public static function errores(): array
    {
        return [[401, 1], [422, 1], [500, 1], [503, 2]];
    }

    #[DataProvider('errores')]
    public function test_errores_sanitizados_y_reintento_solo_ante_503(int $status, int $intentos): void
    {
        Http::fake(['*' => Http::response(['message' => 'ruta-privada-del-servidor'], $status)]);
        $respuesta = $this->actingAs($this->administrador())
            ->getJson('/api/pruebas-api/pendientes-geopagos')
            ->assertStatus(502)->assertJsonPath('message', 'El servicio institucional respondió con error (HTTP '.$status.').');
        $this->assertStringNotContainsString('ruta-privada', $respuesta->getContent());
        Http::assertSentCount($intentos);
    }

    public function test_administrador_inactivo_no_puede_consultar(): void
    {
        $usuario = $this->administrador();
        $usuario->forceFill(['estado' => 'inactivo'])->save();
        $this->actingAs($usuario)->getJson('/api/pruebas-api/configuracion')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_limite_configurable_compartido_entre_listados(): void
    {
        config(['services.institucional.consultas_por_minuto' => 2]);
        Http::fake(['*' => Http::response(['data' => [], 'meta' => ['total' => 0, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false]])]);
        $this->actingAs($this->administrador());
        $this->getJson('/api/pruebas-api/configuracion')->assertOk()->assertJsonPath('consultas_por_minuto', 2);
        $this->getJson('/api/pruebas-api/contribuyentes-geopagos')->assertOk();
        $this->getJson('/api/pruebas-api/pendientes-geopagos')->assertOk();
        $respuesta = $this->getJson('/api/pruebas-api/pendientes-sucive')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertStringContainsString('2 consultas por minuto', $respuesta->json('message'));
        Http::assertSentCount(2);
        $this->actingAs($this->administrador())->getJson('/api/pruebas-api/contribuyentes-sucive')->assertOk();
        Http::assertSentCount(3);
    }

    public static function listados(): array
    {
        $casos = [];
        foreach (['geopagos', 'sucive'] as $origen) {
            foreach (['contribuyentes', 'pendientes', 'canceladas'] as $consulta) {
                $casos[] = ["/api/pruebas-api/{$consulta}-{$origen}".($consulta === 'canceladas' ? '?fecha_desde=2026-03-28&fecha_hasta=2026-03-29' : '')];
            }
        }
        return $casos;
    }

    #[DataProvider('listados')]
    public function test_todos_los_listados_rechazan_inactivos_y_sin_permiso(string $ruta): void
    {
        $sinPermiso = $this->usuarioCon('ver_cartera');
        $sinPermiso->roles()->attach(Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'])->id);
        $this->actingAs($sinPermiso)->getJson($ruta)->assertForbidden();
        $inactivo = $this->administrador();
        $inactivo->update(['estado' => 'inactivo']);
        $this->actingAs($inactivo)->getJson($ruta)->assertForbidden();
        Http::assertNothingSent();
    }

    #[DataProvider('listados')]
    public function test_errores_y_vacios_en_los_seis_listados(string $ruta): void
    {
        Http::fakeSequence()->push(['data' => [], 'meta' => ['total' => 0, 'current_page' => 1, 'per_page' => 25, 'last_page' => 1, 'has_more' => false]])
            ->push(['message' => 'traza-privada clave-secreta usuario-secreto'], 500)
            ->push(['data' => [], 'meta' => ['total' => 0]])
            ->pushStatus(302, ['Location' => 'https://otro.test/']);
        $this->actingAs($this->administrador());
        $this->getJson($ruta)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        for ($i = 0; $i < 3; $i++) {
            $respuesta = $this->getJson($ruta)->assertStatus(502);
            foreach (['traza-privada', 'clave-secreta', 'usuario-secreto', 'otro.test'] as $secreto) {
                $this->assertStringNotContainsString($secreto, $respuesta->getContent());
            }
        }
        Http::assertSentCount(4);
        foreach (['contribuyentes', 'padrones', 'deudas', 'pagos_informados', 'sincronizaciones'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
    }

    public function test_listado_informa_timeout_y_falta_de_configuracion_sin_secretos(): void
    {
        $this->actingAs($this->administrador());
        Http::fake(['*' => Http::failedConnection('secreto-de-conexion')]);
        $respuesta = $this->getJson('/api/pruebas-api/contribuyentes-geopagos')->assertStatus(504);
        $this->assertStringNotContainsString('secreto-de-conexion', $respuesta->getContent());
        config(['services.institucional.password' => null]);
        $this->getJson('/api/pruebas-api/contribuyentes-geopagos')->assertStatus(503)
            ->assertJsonPath('message', 'No se pudo preparar la conexión. Revisá la configuración institucional del backend.');
    }
}
