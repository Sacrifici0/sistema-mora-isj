<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Contribuyente;
use App\Models\Deuda;
use App\Models\Fuente;
use App\Models\Padron;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ImportadorPendientes
{
    /** Tope del parámetro `limite_por_origen`. */
    public const LIMITE_MAXIMO = 100_000;

    /** Personas de la página por cédula normalizada (F5: una consulta por página, no por fila). */
    private array $personas = [];

    public function __construct(private readonly ClienteInstitucional $cliente) {}

    public function importar(): array
    {
        $resultados = [];
        foreach (Fuente::INSTITUCIONALES as $origen) {
            $resultados[$origen] = $this->importarOrigen($origen);
        }

        return $resultados;
    }

    /**
     * $limite corta la importación al llegar a esa cantidad de pendientes del origen.
     * $fechaDesde (AAAA-MM-DD) deja solo deudas con primer vencimiento (DEUDA_DESDE)
     * desde esa fecha: la API no filtra por fecha, así que se recorre todo el origen.
     */
    public function importarOrigen(string $origen, ?\Closure $progreso = null, ?int $ejecucionId = null, ?int $limite = null, ?string $fechaDesde = null): array
    {
        if ($limite !== null && ($limite < 1 || $limite > self::LIMITE_MAXIMO)) {
            throw new \InvalidArgumentException('El límite por origen debe estar entre 1 y '.self::LIMITE_MAXIMO.'.');
        }
        if ($fechaDesde !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fechaDesde)) {
            throw new \InvalidArgumentException('La fecha desde debe tener formato AAAA-MM-DD.');
        }
        $parcial = $limite !== null || $fechaDesde !== null;
        $endpoint = match ($origen) {
            Fuente::GEO_TRIBUTO => 'facturas/pendientes',
            Fuente::SUCIVE => 'sucive/facturas/pendientes',
            default => throw new \InvalidArgumentException('Origen institucional no admitido.'),
        };
        $fuente = Fuente::firstOrCreate(['nombre' => $origen], ['tipo' => 'externa', 'estado' => 'activo']);
        $inicio = now();
        $id = DB::table('importaciones_institucionales')->insertGetId([
            'fuente_id' => $fuente->id, 'endpoint' => $endpoint, 'estado' => 'en_curso',
            'parcial' => $parcial, 'limite' => $limite, 'fecha_inicio' => $inicio,
            'ejecucion_id' => $ejecucionId,
            'documentos_ficticios' => config('services.institucional.documentos_ficticios', false),
        ]);
        $resumen = ['recibidas' => 0, 'revisadas' => 0, 'procesadas' => 0, 'creadas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'con_incidencias' => 0];
        $total = null;
        $error = null;
        try {
            $progreso?->__invoke('consultando', 0);
            // Sin filtro de fecha, el límite se cumple con las primeras filas: no hace falta pedir de a 1000.
            $porPagina = $limite !== null && $fechaDesde === null ? min($limite, 1000) : 1000;
            $alConocerTotal = function (int $cantidad) use (&$total, $limite, $fechaDesde) {
                $total = $limite === null || $fechaDesde !== null ? $cantidad : min($cantidad, $limite);
            };
            // F1: la cartera cambia mientras se pagina; se avisa y se sigue en vez de abortar.
            $alCambiarTotal = function (int $anterior, int $nuevo, int $pagina) use (&$resumen) {
                $resumen['avisos'][] = "El total informado cambió de {$anterior} a {$nuevo} en la página {$pagina}; puede haber registros omitidos o repetidos.";
            };
            foreach ($this->cliente->pendientesParaImportar($origen, $alConocerTotal, $porPagina, $alCambiarTotal) as $pagina) {
                ['filas' => $filas, 'evidencias' => $evidencias] = $pagina;
                $escaneadas = count($filas);
                if ($fechaDesde !== null) {
                    // Una fecha ausente o inválida se conserva para que quede registrada como incidencia.
                    $filas = array_filter($filas, fn ($fila) => ! is_string($fila['DEUDA_DESDE'] ?? null) || $fila['DEUDA_DESDE'] >= $fechaDesde);
                }
                if ($limite !== null) {
                    $filas = array_slice($filas, 0, $limite - $resumen['recibidas'], true);
                }
                // Filas y evidencia original deben conservar la misma posición al filtrar.
                $evidencias = array_values(array_intersect_key($evidencias, $filas));
                $filas = array_values($filas);
                $desplazamiento = $resumen['recibidas'];
                $resumen['recibidas'] += count($filas);
                // Con filtro de fecha el avance se mide contra todo el origen.
                $revisadas = $fechaDesde === null ? count($filas) : $escaneadas;
                $progreso?->__invoke('procesando', $resumen['recibidas'], $resumen, $total);
                $resumen = DB::transaction(function () use ($filas, $evidencias, $endpoint, $fuente, $id, $inicio, $resumen, $desplazamiento, $ejecucionId, $revisadas) {
                    if ($ejecucionId !== null) {
                        $ejecucion = DB::table('ejecuciones_sincronizacion')->where('id', $ejecucionId)->lockForUpdate()->first();
                        if (! $ejecucion || $ejecucion->estado !== 'en_curso') {
                            throw new ImportacionCancelada;
                        }
                    }
                    // Serializa las escrituras de ambos orígenes (también comparten CI).
                    // No se mantiene un bloqueo durante solicitudes HTTP.
                    DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
                    $cms = array_count_values(array_filter(array_map(PendienteInstitucional::cm(...), $filas), fn ($cm) => $cm !== null));
                    $anteriores = DB::table('observaciones_institucionales')->where('importacion_id', $id)
                        ->whereIn('cm', array_keys($cms))->pluck('cm')->flip();
                    $this->personas = $this->cargarPersonas($filas);
                    foreach ($filas as $indice => $fila) {
                        $cm = PendienteInstitucional::cm($fila);
                        $incidencias = PendienteInstitucional::validar($fila);
                        if ($cm !== null && $cms[$cm] > 1) {
                            $incidencias[] = 'CM repetido en la página; no se eligió una fila arbitrariamente.';
                        }
                        if ($cm !== null && $anteriores->has($cm)) {
                            $incidencias[] = 'CM repetido entre páginas; se conservó el registro previamente importado.';
                        }
                        $resultado = ['resultado' => 'pendiente', 'padron_id' => null, 'deuda_id' => null];
                        if ($incidencias === []) {
                            $resultado = $this->guardar($fuente->id, $fila, $inicio, $incidencias);
                        }
                        if ($resultado['resultado'] !== 'pendiente') {
                            $resumen['procesadas']++;
                            $resumen[$resultado['resultado']]++;
                        }
                        if ($incidencias !== []) {
                            $resumen['con_incidencias']++;
                        }
                        DB::table('observaciones_institucionales')->insert([
                            'importacion_id' => $id, 'posicion' => $desplazamiento + $indice + 1, 'cm' => $cm,
                            'version_id' => VersionesPendiente::guardar($fuente->id, $endpoint, $cm, $evidencias[$indice]),
                            'incidencias' => json_encode($incidencias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            ...$resultado,
                        ]);
                    }

                    $resumen['revisadas'] += $revisadas;
                    DB::table('importaciones_institucionales')->where('id', $id)
                        ->update(['resumen' => json_encode($resumen, JSON_THROW_ON_ERROR)]);

                    return $resumen;
                });
                $progreso?->__invoke('consultando', $resumen['recibidas'], $resumen, $total);
                if ($limite !== null && $resumen['recibidas'] >= $limite) {
                    break;
                }
            }
            $estado = $resumen['con_incidencias'] || isset($resumen['avisos']) ? 'con_incidencias' : 'ok';
            $parcial = $parcial || isset($resumen['avisos']);
            DB::transaction(function () use ($id, $ejecucionId, $estado, $resumen, $parcial) {
                if ($ejecucionId !== null) {
                    $ejecucion = DB::table('ejecuciones_sincronizacion')->where('id', $ejecucionId)->lockForUpdate()->first();
                    if (! $ejecucion || $ejecucion->estado !== 'en_curso') {
                        throw new ImportacionCancelada;
                    }
                }
                DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
                $importacion = DB::table('importaciones_institucionales')->where('id', $id)->lockForUpdate()->first();
                if ($importacion->estado !== 'en_curso') {
                    throw new ImportacionCancelada;
                }
                // Una paginación inestable no permite afirmar ausencias.
                $importacion->parcial = $parcial;
                $evaluacion = app(AusenciasPendientes::class)->evaluar($importacion);
                DB::table('importaciones_institucionales')->where('id', $id)->update([
                    'estado' => $estado, 'parcial' => $parcial, 'resumen' => json_encode($resumen, JSON_THROW_ON_ERROR),
                    'evaluacion_ausencias' => $evaluacion, 'fecha_fin' => now(),
                ]);
            });
        } catch (ImportacionCancelada) {
            $estado = 'cancelada';
        } catch (Throwable $e) {
            // No propagar mensajes SQL ni cuerpos HTTP que puedan contener datos personales.
            $estado = 'error';
            $error = match (true) {
                $e instanceof RequestException => 'El servicio institucional respondió con error (HTTP '.$e->response->status().').',
                $e instanceof ConnectionException => 'No se pudo conectar con el servicio institucional.',
                $e instanceof \UnexpectedValueException => 'La respuesta institucional tiene un formato inesperado.',
                default => 'No se pudo completar la importación. Revisá la configuración y la integridad de los datos.',
            };
        }
        // Con avisos de paginación pudo haber filas omitidas: no sirve para afirmar ausencias (GenerarCorte).
        $parcial = $parcial || $estado === 'cancelada' || isset($resumen['avisos']);
        DB::table('importaciones_institucionales')->where('id', $id)->where('estado', 'en_curso')->update([
            'parcial' => $parcial,
            'estado' => $estado, 'resumen' => json_encode($resumen, JSON_THROW_ON_ERROR),
            'error' => $error, 'fecha_fin' => now(),
        ]);

        return ['id' => $id, 'origen' => $origen, 'estado' => $estado, 'parcial' => $parcial, 'limite' => $limite, 'resumen' => $resumen, 'total' => $total, 'error' => $error,
            'evaluacion_ausencias' => DB::table('importaciones_institucionales')->where('id', $id)->value('evaluacion_ausencias')];
    }

    /**
     * Contribuyentes que pueden coincidir con las cédulas de la página, agrupados por
     * cédula normalizada. Incluye documentos locales anteriores a la normalización,
     * sin fusionarlos a ciegas.
     *
     * ponytail: los legados (sin cedula_normalizada) se leen enteros en cada página;
     * la lista se achica a medida que se normalizan. Si creciera, normalizarlos en una migración.
     */
    private function cargarPersonas(array $filas): array
    {
        $validar = ! config('services.institucional.documentos_ficticios', false);
        $cedulas = array_unique(array_filter(array_map(fn ($fila) => CedulaUruguaya::normalizar($fila['DOCUMENTO'] ?? null, $validar), $filas)));
        if ($cedulas === []) {
            return [];
        }
        $personas = [];
        $candidatos = Contribuyente::whereIn('cedula_normalizada', $cedulas)
            ->orWhere(fn ($q) => $q->whereNull('cedula_normalizada')->whereNotNull('documento'))->get();
        foreach ($candidatos as $c) {
            $cedula = $c->cedula_normalizada ?? CedulaUruguaya::normalizar($c->documento, $validar);
            if ($cedula !== null && in_array($cedula, $cedulas, true)) {
                $personas[$cedula][$c->id] = $c;
            }
        }

        return $personas;
    }

    private function guardar(int $fuenteId, array $fila, CarbonInterface $fecha, array &$incidencias): array
    {
        $pendiente = ['resultado' => 'pendiente', 'padron_id' => null, 'deuda_id' => null];
        $padron = Padron::where('fuente_id', $fuenteId)->where('cm', PendienteInstitucional::cm($fila))->first();
        $deuda = $padron ? Deuda::where('padron_id', $padron->id)->where('fuente_id', $fuenteId)->first() : null;
        if ($padron && (! $deuda || $deuda->actualizado_institucional_en === null)) {
            $incidencias[] = 'El padrón coincide con un registro local; requiere revisión antes de importar.';
            app(ContactosPendiente::class)->guardar($padron, $fila, null, $incidencias);

            return [...$pendiente, 'padron_id' => $padron->id, 'deuda_id' => $deuda?->id];
        }
        if ($deuda?->actualizado_institucional_en?->greaterThan($fecha)) {
            $incidencias[] = 'Existe una actualización institucional posterior a esta consulta.';

            return $pendiente;
        }
        $validarVerificador = ! config('services.institucional.documentos_ficticios', false);
        $documento = $fila['DOCUMENTO'] ?? null;
        $cedula = CedulaUruguaya::normalizar($documento, $validarVerificador);
        if ($padron?->contribuyente_id && ($cedula === null || $padron->contribuyente->cedula_normalizada !== $cedula)) {
            $incidencias[] = 'La identidad informada no coincide con el titular vinculado.';
            app(ContactosPendiente::class)->guardar($padron, $fila, null, $incidencias);

            return [...$pendiente, 'padron_id' => $padron->id, 'deuda_id' => $deuda?->id];
        }
        $persona = null;
        $cambioPersona = false;
        if ($cedula !== null) {
            $coincidencias = $this->personas[$cedula] ?? [];
            if (count($coincidencias) > 1) {
                $incidencias[] = 'Hay varias personas locales con la misma cédula; se requiere revisión.';

                return $pendiente;
            }
            $persona = reset($coincidencias) ?: new Contribuyente;
            $nombre = isset($fila['PERSONA']) && trim($fila['PERSONA']) !== '' ? $fila['PERSONA'] : null;
            if ($persona->exists && $persona->nombre !== null && $nombre !== null && $persona->nombre !== $nombre) {
                $incidencias[] = 'La misma cédula tiene un nombre informado diferente; se conserva el nombre local.';
            } elseif ($persona->nombre === null) {
                $persona->nombre = $nombre;
            }
            $persona->cedula_normalizada = $cedula;
            if (! $persona->exists) {
                $persona->documento = (string) $fila['DOCUMENTO'];
            }
            if ($persona->isDirty() || ! $persona->exists) {
                $cambioPersona = true;
                $persona->save();
                $this->personas[$cedula][$persona->id] = $persona;
            }
        } else {
            $incidencias[] = match (true) {
                $documento === null || (is_string($documento) && trim($documento) === '') => 'Documento ausente; padrón pendiente de vinculación.',
                CedulaUruguaya::normalizar($documento, false) === null => 'Formato de documento inválido; padrón pendiente de vinculación.',
                default => 'Dígito verificador inválido; padrón pendiente de vinculación.',
            };
        }
        $padron ??= new Padron(['fuente_id' => $fuenteId, 'cm' => PendienteInstitucional::cm($fila)]);
        $padron->fill([...PendienteInstitucional::padron($fila), 'contribuyente_id' => $persona?->id]);
        CamposPendiente::aplicar($padron, $fila, CamposPendiente::PADRON, $incidencias);
        $cambioPadron = $padron->isDirty();
        if ($cambioPadron || ! $padron->exists) {
            $padron->save();
        }
        $nombreInformado = $fila['PERSONA'] ?? null;
        $identidadSegura = $persona && ($nombreInformado === null || trim($nombreInformado) === '' || $persona->nombre === $nombreInformado);
        $cambioContactos = app(ContactosPendiente::class)->guardar($padron, $fila, $identidadSegura ? $persona->id : null, $incidencias);
        $nueva = $deuda === null;
        $deuda ??= new Deuda([
            'padron_id' => $padron->id, 'fuente_id' => $fuenteId,
            'estado' => 'pendiente', 'importe_total' => null, 'dias_mora' => null,
        ]);
        $deuda->fill(PendienteInstitucional::deuda($fila));
        CamposPendiente::aplicar($deuda, $fila, CamposPendiente::DEUDA, $incidencias);
        $resultado = $nueva ? 'creadas' : (($cambioPersona || $cambioPadron || $cambioContactos || $deuda->isDirty()) ? 'actualizadas' : 'sin_cambios');
        $deuda->actualizado_institucional_en = $fecha;
        $deuda->save();

        return ['resultado' => $resultado, 'padron_id' => $padron->id, 'deuda_id' => $deuda->id];
    }
}
