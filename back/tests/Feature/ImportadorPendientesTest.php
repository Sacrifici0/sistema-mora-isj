<?php

namespace Tests\Feature;

use App\Integrations\Institucional\CedulaUruguaya;
use App\Integrations\Institucional\ImportadorPendientes;
use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Padron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use App\Models\Accion;
use Tests\TestCase;

class ImportadorPendientesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.institucional.base_url' => 'https://institucional.test',
            'services.institucional.usuario' => 'usuario', 'services.institucional.password' => 'secreto']);
        Http::preventStrayRequests();
    }

    private function fila(array $cambios = []): array
    {
        // Identidad sintética para pruebas; no representa a una persona real.
        return array_replace([
            'CM' => 123, 'NUMERO_PADRON' => '00123', 'PADTIPO' => 'COM', 'PERSONA' => 'Persona ficticia',
            'DOCUMENTO' => '1.234.567-2', 'TELEFONO' => null, 'EMAIL' => '',
            'IMPORTE_DEUDA' => '1234.50', 'TRIBUTOS_DEUDA' => '1, 2', 'ANIOS_DEUDA' => '2025, 2026',
            'CONVENIO' => 'SI', 'DEUDA_DESDE' => '2025-01-15', 'ULTIMO_VENCIMIENTO' => '2026-10-01',
        ], $cambios);
    }

    private function pagina(array $filas, int $numero = 1, ?int $total = null): array
    {
        $total ??= count($filas);

        return ['data' => $filas, 'meta' => ['total' => $total, 'current_page' => $numero, 'per_page' => 1000,
            'last_page' => max(1, (int) ceil($total / 1000)), 'has_more' => $numero * 1000 < $total]];
    }

    private function importar(string $origen = 'Geo Tributo'): array
    {
        return app(ImportadorPendientes::class)->importarOrigen($origen);
    }

    public function test_filtro_de_fecha_y_limite_conservan_la_evidencia_de_la_fila_correcta(): void
    {
        $filas = [
            $this->fila(['CM' => 1, 'DEUDA_DESDE' => '2024-01-01']),
            $this->fila(['CM' => 2, 'DEUDA_DESDE' => '2026-01-01', 'IMPORTE_DEUDA' => '42.75']),
            $this->fila(['CM' => 3, 'DEUDA_DESDE' => '2026-02-01']),
        ];
        Http::fake(['*' => Http::response($this->pagina($filas))]);
        $resultado = app(ImportadorPendientes::class)->importarOrigen('Geo Tributo', limite: 1, fechaDesde: '2026-01-01');

        $this->assertSame('ok', $resultado['estado']);
        $this->assertSame('omitida_parcial', $resultado['evaluacion_ausencias']);
        $this->assertDatabaseCount('deudas', 1);
        $observacion = DB::table('observaciones_institucionales as o')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')->first(['o.cm', 'v.datos']);
        $this->assertSame('2', $observacion->cm);
        $esperada = $filas[1];
        ksort($esperada);
        $this->assertSame($esperada, json_decode($observacion->datos, true));
        $this->assertDatabaseCount('revisiones_pendientes', 0);
    }

    public function test_cambio_de_total_no_genera_ausencias_ni_referencia_completa(): void
    {
        Http::fakeSequence()
            ->push($this->pagina([$this->fila(['CM' => 2001])]))
            ->push($this->pagina(array_map(fn ($cm) => $this->fila(['CM' => $cm]), range(1, 1000)), total: 1002))
            ->push($this->pagina([$this->fila(['CM' => 1001])], numero: 2, total: 1001));
        $this->importar();
        $resultado = $this->importar();

        $this->assertSame('con_incidencias', $resultado['estado']);
        $this->assertTrue($resultado['parcial']);
        $this->assertSame('omitida_parcial', $resultado['evaluacion_ausencias']);
        $this->assertDatabaseHas('importaciones_institucionales', ['id' => $resultado['id'], 'parcial' => true]);
        $this->assertDatabaseCount('revisiones_pendientes', 0);
        $this->assertSame(0, Deuda::whereNotNull('ausencia_detectada_en')->count());
    }

    public function test_formato_actual_con_padron_numerico_y_fecha_inicial_de_deuda(): void
    {
        $fila = $this->fila(['CM' => 1025, 'NUMERO_PADRON' => 100020, 'BLOCK' => '', 'UNIDAD' => '',
            'PADTIPO' => 'CIU', 'COD_CONTRIBUYENTE' => 80000042, 'DIRECCION' => null, 'NUMERO_PUERTA' => null,
            'TRIBUTOS_DEUDA' => '201, 2401, 3101, 3801', 'CANT_FACT_VENC' => 136, 'CANT_FACT_CON_DEUDA' => 129,
            'ANIO_DESDE' => 2020, 'ANIO_HASTA' => 2026, 'CANT_ANIOS_DEUDA' => 6,
            'DEUDA_DESDE' => '2020-12-30', 'ULTIMO_VENCIMIENTO' => '2026-10-08',
            'ANIOS_DEUDA' => '2020, 2022, 2023, 2024, 2025, 2026', 'DEUDA_FACTURAS' => '52688.71',
            'SALDO_A_FAVOR' => '0.00', 'CREDITO_DESCONTADO' => '0.00', 'IMPORTE_DEUDA' => '52688.71']);
        Http::fake(['*' => Http::response($this->pagina([$fila]))]);
        $this->assertSame('ok', $this->importar()['estado']);
        $this->assertDatabaseHas('padrones', ['cm' => '1025', 'numero_padron' => '100020', 'pad_tipo' => 'CIU']);
        $this->assertDatabaseHas('deudas', ['fecha_primera_vencida' => '2020-12-30', 'importe_vencido' => '52688.71']);
        $guardada = json_decode(DB::table('versiones_pendientes_institucionales')->value('datos'), true);
        $this->assertSame(136, $guardada['CANT_FACT_VENC']);
        $this->assertSame('0.00', $guardada['CREDITO_DESCONTADO']);
    }

    #[Group('SIN-01')]
    public function test_identidad_cedula_y_todos_los_registros_por_origen_sin_inventar_datos(): void
    {
        $filas = array_map(fn ($cm) => $this->fila(['CM' => $cm]), range(1, 100));
        Http::fake(['*' => Http::response($this->pagina($filas))]);
        $resultado = app(ImportadorPendientes::class)->importar();
        foreach ($resultado as $origen) {
            $this->assertSame('ok', $origen['estado']);
            $this->assertSame(100, $origen['resumen']['recibidas']);
            $this->assertSame(100, $origen['resumen']['creadas']);
            $this->assertFalse($origen['parcial']);
            $this->assertNull($origen['limite']);
        }
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r['page'] == 1 && $r['per_page'] == 1000 && $r['include_total'] === 'true');
        foreach (['/facturas/pendientes?', '/sucive/facturas/pendientes?'] as $ruta) {
            Http::assertSent(fn ($r) => str_contains($r->url(), '/api/v1/utec'.$ruta)
                && $r->hasHeader('Authorization', 'Basic '.base64_encode('usuario:secreto')));
        }
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertDatabaseCount('padrones', 200);
        $this->assertDatabaseCount('deudas', 200);
        $this->assertDatabaseCount('observaciones_institucionales', 200);
        foreach (['facturas', 'convenios', 'acciones', 'contactos', 'sincronizaciones'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
        $persona = Contribuyente::first();
        $this->assertSame('12345672', $persona->cedula_normalizada);
        $this->assertNull($persona->codigo_contribuyente);
        $deuda = Deuda::first();
        foreach (['importe_total', 'dias_mora', 'rango_mora_id', 'clase_deudor_id', 'tributo_id'] as $campo) {
            $this->assertNull($deuda->$campo);
        }
        $this->assertSame('1, 2', $deuda->tributos_informados);
        $this->assertSame('SI', $deuda->convenio_informado);
    }

    #[Group('SIN-02')]
    public function test_repeticion_actualiza_sin_duplicar_y_ausencia_no_cancela(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()]))
            ->push($this->pagina([$this->fila(['DOCUMENTO' => '12345672'])]))
            ->push($this->pagina([$this->fila(['IMPORTE_DEUDA' => '-12.30'])]))
            ->push($this->pagina([]));
        $this->assertSame(1, $this->importar()['resumen']['creadas']);
        $this->assertSame(1, $this->importar()['resumen']['sin_cambios']);
        $this->assertSame(1, $this->importar()['resumen']['actualizadas']);
        $this->assertSame(0, $this->importar()['resumen']['procesadas']);
        $this->assertDatabaseCount('deudas', 1);
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertSame('-12.30', Deuda::first()->importe_vencido);
        $this->assertSame('pendiente', Deuda::first()->estado);
    }

    #[Group('SIN-01')]
    public function test_recorre_todas_las_paginas_de_ambos_origenes_y_acumula_posiciones(): void
    {
        Http::fake(fn ($solicitud) => Http::response($this->pagina(
            array_map(fn ($cm) => $this->fila(['CM' => $cm]), $solicitud['page'] == 1 ? range(1, 1000) : [1001]),
            (int) $solicitud['page'], 1001,
        )));
        $resultados = app(ImportadorPendientes::class)->importar();
        foreach ($resultados as $resultado) {
            $this->assertSame('ok', $resultado['estado']);
            $this->assertSame(1001, $resultado['resumen']['creadas']);
            $this->assertSame(1001, $resultado['resumen']['recibidas']);
            $this->assertDatabaseHas('observaciones_institucionales', [
                'importacion_id' => $resultado['id'], 'posicion' => 1001, 'cm' => '1001',
            ]);
        }
        Http::assertSentCount(4);
        $this->assertDatabaseCount('deudas', 2002);
    }

    #[Group('SIN-03')]
    public function test_fallo_en_segunda_pagina_conserva_lote_confirmado_y_contadores(): void
    {
        $filas = array_fill(0, 1000, $this->fila(['CM' => 'invalido']));
        Http::fakeSequence()->push($this->pagina($filas, 1, 1001))->push('error privado', 500);
        $avances = [];
        $resultado = app(ImportadorPendientes::class)->importarOrigen('Geo Tributo',
            function ($fase, $cantidad) use (&$avances) {
                $avances[] = $cantidad;
            });
        $this->assertSame('error', $resultado['estado']);
        $this->assertSame(1000, $resultado['resumen']['recibidas']);
        $this->assertSame(1000, $resultado['resumen']['con_incidencias']);
        $this->assertContains(1000, $avances);
        $this->assertDatabaseCount('observaciones_institucionales', 1000);
        Http::assertSentCount(2);
    }

    #[Group('SIN-02')]
    public function test_cm_repetido_entre_paginas_no_sobrescribe_el_registro_anterior(): void
    {
        $filas = [$this->fila(), ...array_fill(0, 999, $this->fila(['CM' => 'invalido']))];
        Http::fakeSequence()->push($this->pagina($filas, 1, 1001))
            ->push($this->pagina([$this->fila(['IMPORTE_DEUDA' => '9'])], 2, 1001));
        $resultado = $this->importar();
        $this->assertSame('con_incidencias', $resultado['estado']);
        $this->assertSame(1, $resultado['resumen']['creadas']);
        $this->assertSame(1000, $resultado['resumen']['con_incidencias']);
        $this->assertSame('1234.50', Deuda::first()->importe_vencido);
    }

    public function test_documentos_invalidos_y_nombre_ausente_no_generan_personas_ficticias(): void
    {
        $filas = array_map(fn ($doc, $i) => $this->fila(['CM' => $i + 1, 'DOCUMENTO' => $doc]),
            [null, '', '00000000', 'CI12345672', '12345673'], range(0, 4));
        $filas[] = $this->fila(['CM' => 6, 'PERSONA' => null]);
        Http::fake(['*' => Http::response($this->pagina($filas))]);
        $resultado = $this->importar('SUCIVE');
        $this->assertSame(5, $resultado['resumen']['con_incidencias']);
        $this->assertSame(6, $resultado['resumen']['procesadas']);
        $this->assertSame(5, Padron::whereNull('contribuyente_id')->count());
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertNull(Contribuyente::first()->nombre);
    }

    public function test_cambios_de_titular_y_documento_ausente_no_reasignan_ni_actualizan_deuda(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()]))
            ->push($this->pagina([$this->fila(['DOCUMENTO' => '23456783', 'IMPORTE_DEUDA' => '9'])]))
            ->push($this->pagina([$this->fila(['DOCUMENTO' => null, 'IMPORTE_DEUDA' => '8'])]));
        $this->importar();
        foreach ([1, 2] as $intento) {
            $resultado = $this->importar();
            $this->assertSame(0, $resultado['resumen']['procesadas']);
            $this->assertSame(1, $resultado['resumen']['con_incidencias']);
        }
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertSame('1234.50', Deuda::first()->importe_vencido);
    }

    #[Group('SIN-04')]
    public function test_nombre_discrepante_conserva_persona_y_contactos_locales(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()]))
            ->push($this->pagina([$this->fila(['PERSONA' => 'Otro nombre ficticio', 'TELEFONO' => 'dato recibido'])]));
        $this->importar();
        $persona = Contribuyente::first();
        $persona->contactos()->create(['tipo' => 'Email', 'valor' => 'local@example.test', 'principal' => true]);
        $resultado = $this->importar();
        $this->assertSame(1, $resultado['resumen']['con_incidencias']);
        $this->assertSame('Persona ficticia', $persona->fresh()->nombre);
        $this->assertDatabaseHas('contactos', ['valor' => 'local@example.test', 'principal' => true]);
        $this->assertDatabaseCount('contactos', 1);
    }

    public function test_nulos_y_decimales_json_se_conservan_sin_pasarlos_por_float(): void
    {
        $cuerpo = json_encode($this->pagina([
            $this->fila(['CM' => 1, 'IMPORTE_DEUDA' => null]),
            $this->fila(['CM' => 2, 'IMPORTE_DEUDA' => '__NUMERO__']),
            $this->fila(['CM' => 3, 'IMPORTE_DEUDA' => '__PRECISION__']),
        ]));
        $cuerpo = str_replace(['"__NUMERO__"', '"__PRECISION__"'], ['999999999999.99', '123456789.123456789'], $cuerpo);
        Http::fake(['*' => Http::response($cuerpo, 200, ['Content-Type' => 'application/json'])]);
        $resultado = $this->importar();
        $this->assertSame(2, $resultado['resumen']['procesadas']);
        $this->assertSame(1, $resultado['resumen']['con_incidencias']);
        $this->assertNull(Deuda::orderBy('id')->first()->importe_vencido);
        $this->assertSame('999999999999.99', Deuda::orderByDesc('id')->first()->importe_vencido);
        $observacion = DB::table('observaciones_institucionales as o')
            ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')->where('o.posicion', 3)->value('v.datos');
        $this->assertStringContainsString('"IMPORTE_DEUDA":123456789.123456789', $observacion);
    }

    public function test_filas_invalidas_se_registran_sin_inventar_valores(): void
    {
        Http::fake(['*' => Http::response($this->pagina([
            $this->fila(['CM' => 'no-numero']),
            $this->fila(['CM' => 2, 'DEUDA_DESDE' => '2026-02-30']),
            $this->fila(['CM' => 3, 'IMPORTE_DEUDA' => '1000000000000.00']),
            $this->fila(['CM' => 4, 'CONVENIO' => 'OTRO']),
            $this->fila(['CM' => 5, 'IMPORTE_DEUDA' => '1.234']),
        ]))]);
        $resultado = $this->importar();
        $this->assertSame(5, $resultado['resumen']['con_incidencias']);
        $this->assertDatabaseCount('deudas', 0);
        $this->assertDatabaseCount('contribuyentes', 0);
        $this->assertDatabaseCount('observaciones_institucionales', 5);
    }

    public function test_cm_repetidos_no_usan_la_ultima_fila(): void
    {
        Http::fake(['*' => Http::response($this->pagina([$this->fila(), $this->fila(['CM' => '00123', 'IMPORTE_DEUDA' => '9'])]))]);
        $this->assertSame(2, $this->importar()['resumen']['con_incidencias']);
        $this->assertDatabaseCount('padrones', 0);
        $this->assertDatabaseCount('deudas', 0);
    }

    #[Group('SIN-03')]
    public function test_fallo_de_un_origen_no_impide_el_otro_y_no_expone_cuerpo(): void
    {
        Http::fakeSequence()->push('traza-privada secreto', 500)->push($this->pagina([$this->fila()]));
        $resultado = app(ImportadorPendientes::class)->importar();
        $this->assertSame('error', $resultado['Geo Tributo']['estado']);
        $this->assertSame('ok', $resultado['SUCIVE']['estado']);
        $this->assertStringNotContainsString('traza-privada', json_encode($resultado));
        $this->assertDatabaseCount('deudas', 1);
        $this->assertDatabaseCount('importaciones_institucionales', 2);
    }

    #[Group('SIN-03')]
    public function test_paginas_invalidas_y_redirecciones_no_escriben_cartera(): void
    {
        Http::fakeSequence()->push('<html>privado</html>')->push($this->pagina(array_fill(0, 1001, $this->fila())))
            ->push(['data' => []])->push('', 302, ['Location' => 'https://otro.test']);
        foreach (range(1, 4) as $intento) {
            $this->assertSame('error', $this->importar()['estado']);
        }
        Http::assertSentCount(4);
        $this->assertDatabaseCount('deudas', 0);
        $this->assertDatabaseCount('observaciones_institucionales', 0);
    }

    public function test_coincidencias_locales_no_se_fusionan_ni_sobrescriben(): void
    {
        $fuente = Fuente::create(['nombre' => 'Geo Tributo']);
        $persona = Contribuyente::create(['codigo_contribuyente' => 'demo', 'nombre' => 'Demostración']);
        Padron::create(['fuente_id' => $fuente->id, 'cm' => '123', 'contribuyente_id' => $persona->id]);
        Http::fake(['*' => Http::response($this->pagina([$this->fila()]))]);
        $this->assertSame(1, $this->importar()['resumen']['con_incidencias']);
        $this->assertDatabaseCount('deudas', 0);
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertSame('Demostración', $persona->fresh()->nombre);
    }

    public function test_cedulas_locales_duplicadas_requieren_revision(): void
    {
        foreach (['1.234.567-2', '12345672'] as $i => $documento) {
            Contribuyente::create(['codigo_contribuyente' => 'local-'.$i, 'nombre' => 'Persona ficticia', 'documento' => $documento]);
        }
        Http::fake(['*' => Http::response($this->pagina([$this->fila()]))]);
        $this->assertSame(1, $this->importar()['resumen']['con_incidencias']);
        $this->assertDatabaseCount('contribuyentes', 2);
        $this->assertDatabaseCount('deudas', 0);
    }

    public function test_cedula_antigua_y_verificador(): void
    {
        $this->assertSame('01234561', CedulaUruguaya::normalizar('123.456-1'));
        $this->assertSame('12345672', CedulaUruguaya::normalizar(' 1.234.567-2 '));
        foreach (['00000000', '12345673', 'CI12345672', '', null] as $valor) {
            $this->assertNull(CedulaUruguaya::normalizar($valor));
        }
    }

    public function test_modo_ficticio_vincula_existentes_sin_duplicar_y_mantiene_conflictos(): void
    {
        $fila = $this->fila(['DOCUMENTO' => '1.234.567-3']);
        Http::fakeSequence()->push($this->pagina([$fila]))->push($this->pagina([$fila]))
            ->push($this->pagina([$fila]))->push($this->pagina([$fila]))
            ->push($this->pagina([$this->fila(['DOCUMENTO' => '23456784'])]))->push($this->pagina([$fila]));
        $this->assertSame(1, $this->importar()['resumen']['con_incidencias']);
        $deudaId = Deuda::first()->id;
        $this->assertNull(Padron::first()->contribuyente_id);
        config(['services.institucional.documentos_ficticios' => true]);
        $this->assertSame(1, $this->importar()['resumen']['actualizadas']);
        $this->assertSame(1, $this->importar()['resumen']['sin_cambios']);
        $this->assertSame('ok', $this->importar('SUCIVE')['estado']);
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertDatabaseCount('deudas', 2);
        $this->assertSame($deudaId, Deuda::orderBy('id')->first()->id);
        $this->assertSame('12345673', Contribuyente::first()->cedula_normalizada);
        $this->assertDatabaseHas('importaciones_institucionales', ['documentos_ficticios' => true]);
        $this->assertSame(0, $this->importar()['resumen']['procesadas']);
        $this->assertDatabaseCount('contribuyentes', 1);
        config(['services.institucional.documentos_ficticios' => false]);
        $this->assertSame(0, $this->importar()['resumen']['procesadas']);
        $this->assertSame('12345673', Contribuyente::first()->cedula_normalizada);
    }

    public function test_modo_ficticio_no_admite_ausentes_ni_formatos_invalidos_y_desglosa_motivos(): void
    {
        config(['services.institucional.documentos_ficticios' => true]);
        Http::fake(['*' => Http::response($this->pagina([
            $this->fila(['CM' => 1, 'DOCUMENTO' => null]),
            $this->fila(['CM' => 2, 'DOCUMENTO' => 'CI12345673']),
            $this->fila(['CM' => 3, 'DOCUMENTO' => '00000000']),
        ]))]);
        $this->assertSame(3, $this->importar()['resumen']['con_incidencias']);
        $this->assertDatabaseCount('contribuyentes', 0);
        $motivos = DB::table('observaciones_institucionales')->orderBy('id')->pluck('incidencias')->map(fn ($j) => json_decode($j, true)[0]);
        $this->assertStringStartsWith('Documento ausente', $motivos[0]);
        $this->assertStringStartsWith('Formato de documento inválido', $motivos[1]);
    }

    public function test_recupera_persona_local_por_documento_y_vincula_padron_pendiente(): void
    {
        $persona = Contribuyente::create(['codigo_contribuyente' => 'local', 'nombre' => 'Persona ficticia', 'documento' => '12345672']);
        Http::fakeSequence()->push($this->pagina([$this->fila(['DOCUMENTO' => null])]))
            ->push($this->pagina([$this->fila()]));
        $this->importar();
        $this->assertNull(Padron::first()->contribuyente_id);
        $this->assertSame('ok', $this->importar()['estado']);
        $this->assertDatabaseCount('contribuyentes', 1);
        $this->assertSame($persona->id, Padron::first()->contribuyente_id);
        $this->assertSame('12345672', $persona->fresh()->cedula_normalizada);
    }

    public function test_error_de_persistencia_revierte_toda_la_pagina_sin_filtrar_datos(): void
    {
        DB::statement('ALTER TABLE deudas ADD CONSTRAINT prueba_importacion CHECK (importe_vencido <> 999)');
        Http::fake(['*' => Http::response($this->pagina([
            $this->fila(), $this->fila(['CM' => 456, 'IMPORTE_DEUDA' => '999', 'PERSONA' => 'dato-privado']),
        ]))]);
        try {
            $resultado = $this->importar();
            $this->assertSame('error', $resultado['estado']);
            $this->assertSame(2, $resultado['resumen']['recibidas']);
            $this->assertSame(0, $resultado['resumen']['procesadas']);
            $this->assertStringNotContainsString('dato-privado', json_encode($resultado));
            foreach (['deudas', 'padrones', 'contribuyentes', 'observaciones_institucionales', 'versiones_pendientes_institucionales'] as $tabla) {
                $this->assertDatabaseCount($tabla, 0);
            }
        } finally {
            DB::statement('ALTER TABLE deudas DROP CONSTRAINT prueba_importacion');
        }
    }

    public function test_timeout_y_configuracion_ausente_no_modifican_cartera(): void
    {
        Http::fake(['*' => Http::failedConnection('secreto-de-conexion')]);
        $resultado = $this->importar();
        $this->assertSame('error', $resultado['estado']);
        $this->assertStringNotContainsString('secreto-de-conexion', json_encode($resultado));
        config(['services.institucional.password' => null]);
        $this->assertSame('error', $this->importar()['estado']);
        $this->assertDatabaseCount('deudas', 0);
    }

    public function test_observacion_preserva_campos_desconocidos_nulos_y_vacios(): void
    {
        Http::fake(['*' => Http::response($this->pagina([$this->fila([
            'MATRICULA' => 'ABC1234', 'BLOCK' => '', 'UNIDAD' => null,
            'ORIGEN_DATOS_PERSONALES' => 'CONVENIO', 'CM_CONVENIO_DATOS_PERSONALES' => '789',
            'NUEVO_CAMPO' => 'valor original',
        ])]))]);
        $this->assertSame('ok', $this->importar('SUCIVE')['estado']);
        $datos = json_decode(DB::table('versiones_pendientes_institucionales')->value('datos'), true);
        $this->assertSame('', $datos['BLOCK']);
        $this->assertNull($datos['UNIDAD']);
        $this->assertArrayNotHasKey('LOCALIDAD', $datos);
        $this->assertSame('valor original', $datos['NUEVO_CAMPO']);
        $this->assertSame('CONVENIO', $datos['ORIGEN_DATOS_PERSONALES']);
        $this->assertSame('789', $datos['CM_CONVENIO_DATOS_PERSONALES']);
        $this->assertSame('ABC1234', Padron::first()->matricula);
    }

    public function test_cartera_expone_decimales_nulos_personas_pendientes_y_datos_con_procedencia(): void
    {
        $this->travelTo(Carbon::parse('2026-10-27 12:00:00', 'America/Montevideo'));
        Http::fake(['*' => Http::response($this->pagina([
            $this->fila(['CM' => 1, 'DOCUMENTO' => null, 'IMPORTE_DEUDA' => null, 'EMAIL' => 'informado@example.test']),
            $this->fila(['CM' => 2, 'IMPORTE_DEUDA' => '999999999999.99']),
            $this->fila(['CM' => 3, 'IMPORTE_DEUDA' => '-0.01']),
        ]))]);
        $this->importar();
        $this->actingAs($this->usuarioCon('ver_cartera'));
        $respuesta = $this->getJson('/api/cartera?orden=importe&direccion=desc')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.importe_vencido', '999999999999.99')
            ->assertJsonPath('data.2.contribuyente.id', null)->assertJsonPath('data.2.importe_vencido', null)
            ->assertJsonPath('data.2.importe_total', null)->assertJsonPath('data.2.dias_mora', 650)
            ->assertJsonPath('data.2.convenio_informado', 'SI')->assertJsonPath('data.2.tiene_convenio', false);
        $id = $respuesta->json('data.2.id');
        $this->getJson('/api/cartera/'.$id)->assertOk()->assertJsonPath('padron.contribuyente', null)
            ->assertJsonPath('fecha_primera_vencida', '2025-01-15')
            ->assertJsonPath('observacion_institucional.datos.EMAIL', 'informado@example.test')
            ->assertJsonPath('observacion_institucional.resultado', 'creadas');
        $this->getJson('/api/cartera?q=1.234.567-2')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/cartera?convenio_informado=SI&sin_clasificar=1')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/cartera/resumen')->assertOk()->assertJsonPath('deuda_vencida', '999999999999.98')
            ->assertJsonPath('sin_importe', 1)->assertJsonPath('sin_clasificar', 3);
        $this->getJson('/api/cartera?importe_min=0')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/padrones/'.Deuda::find($id)->padron_id)->assertOk()
            ->assertJsonPath('data.deudas.0.importe_total', null);
        $this->assertDatabaseCount('contactos', 1);
        $this->assertDatabaseHas('contactos', ['valor' => 'informado@example.test', 'contribuyente_id' => null]);
    }

    public function test_fecha_desde_filtra_por_primer_vencimiento_y_un_cambio_de_total_no_aborta(): void
    {
        $viejas = array_map(fn ($cm) => $this->fila(['CM' => $cm, 'DEUDA_DESDE' => '2020-01-01']), range(3, 1002));
        $nuevas = [$this->fila(['CM' => 1, 'DEUDA_DESDE' => '2026-01-01']), $this->fila(['CM' => 2, 'DEUDA_DESDE' => '2025-06-01'])];
        Http::fakeSequence()->push($this->pagina($viejas, 1, 1001))->push($this->pagina($nuevas, 2, 1002));

        $r = app(ImportadorPendientes::class)->importarOrigen('SUCIVE', fechaDesde: '2025-06-01');

        $this->assertSame('con_incidencias', $r['estado']);
        $this->assertTrue($r['parcial']);
        $this->assertSame([2, 1002, 2], [$r['resumen']['recibidas'], $r['resumen']['revisadas'], $r['resumen']['creadas']]);
        $this->assertStringContainsString('cambió de 1001 a 1002', $r['resumen']['avisos'][0]);
        $this->assertEqualsCanonicalizing(['1', '2'], Padron::pluck('cm')->all());
    }

    public function test_limite_por_origen_corta_al_llegar_a_la_cantidad_pedida(): void
    {
        $filas = array_map(fn ($cm) => $this->fila(['CM' => $cm, 'DEUDA_DESDE' => $cm % 2 ? '2026-01-01' : '2020-01-01']), range(1, 6));
        Http::fake(['*' => Http::response($this->pagina($filas))]);

        $r = app(ImportadorPendientes::class)->importarOrigen('Geo Tributo', limite: 2, fechaDesde: '2025-01-01');

        $this->assertSame(['ok', 2, 2], [$r['estado'], $r['limite'], $r['resumen']['recibidas']]);
        $this->assertEqualsCanonicalizing(['1', '3'], Padron::pluck('cm')->all());
        Http::assertSent(fn ($solicitud) => $solicitud['per_page'] == 1000);
        $this->expectException(\InvalidArgumentException::class);
        app(ImportadorPendientes::class)->importarOrigen('Geo Tributo', limite: ImportadorPendientes::LIMITE_MAXIMO + 1);
    }

    #[Group('SIN-03')]
    public function test_respuesta_200_sin_data_no_importa_parcial(): void
    {
        Http::fake(['*' => Http::response(['foo' => [], 'meta' => ['total' => 1, 'current_page' => 1, 'last_page' => 1]])]);

        $this->assertSame('error', $this->importar()['estado']);
        $this->assertDatabaseCount('deudas', 0);
        $this->assertDatabaseCount('padrones', 0);
    }

    #[Group('SIN-04')]
    public function test_actualizar_la_deuda_conserva_sus_gestiones_locales(): void
    {
        Http::fakeSequence()->push($this->pagina([$this->fila()]))
            ->push($this->pagina([$this->fila(['IMPORTE_DEUDA' => '999.99'])]));
        $this->importar();
        $deuda = Deuda::firstOrFail();
        $accion = Accion::factory()->create(['deuda_id' => $deuda->id, 'descripcion' => 'Gestión local']);

        $this->assertSame(1, $this->importar()['resumen']['actualizadas']);

        $this->assertSame('999.99', $deuda->refresh()->importe_vencido);
        $this->assertDatabaseCount('deudas', 1);
        $this->assertDatabaseHas('acciones', ['id' => $accion->id, 'deuda_id' => $deuda->id, 'descripcion' => 'Gestión local']);
    }
}
