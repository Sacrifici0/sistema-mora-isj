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
    public function __construct(private readonly ClienteInstitucional $cliente) {}

    public function importar(): array
    {
        $resultados = [];
        foreach (['GeoPagos', 'SUCIVE'] as $origen) {
            $resultados[$origen] = $this->importarOrigen($origen);
        }

        return $resultados;
    }

    public function importarOrigen(string $origen, ?\Closure $progreso = null, ?int $ejecucionId = null, ?int $limite = null): array
    {
        if ($limite !== null && ($limite !== 10 || ! app()->environment('local'))) {
            throw new \InvalidArgumentException('La carga limitada de pendientes está disponible solo en desarrollo local y admite 10 registros por origen.');
        }
        $endpoint = match ($origen) {
            'GeoPagos' => 'facturas/pendientes',
            'SUCIVE' => 'sucive/facturas/pendientes',
            default => throw new \InvalidArgumentException('Origen institucional no admitido.'),
        };
        $fuente = Fuente::firstOrCreate(['nombre' => $origen], ['tipo' => 'externa', 'estado' => 'activo']);
        $inicio = now();
        $id = DB::table('importaciones_institucionales')->insertGetId([
            'fuente_id' => $fuente->id, 'endpoint' => $endpoint, 'estado' => 'en_curso',
            'parcial' => $limite !== null, 'limite' => $limite, 'fecha_inicio' => $inicio,
            'ejecucion_id' => $ejecucionId,
            'documentos_ficticios' => config('services.institucional.documentos_ficticios', false),
        ]);
        $resumen = ['recibidas' => 0, 'revisadas' => 0, 'procesadas' => 0, 'creadas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'con_incidencias' => 0];
        $total = null;
        $error = null;
        try {
            $progreso?->__invoke('consultando', 0);
            foreach ($this->cliente->pendientesParaImportar($origen, function (int $cantidad) use (&$total, $limite) {
                $total = $limite === null ? $cantidad : min($cantidad, $limite);
            }, $limite ?? 1000) as $pagina) {
                ['filas' => $filas, 'evidencias' => $evidencias] = $pagina;
                $desplazamiento = $resumen['recibidas'];
                $resumen['recibidas'] += count($filas);
                $progreso?->__invoke('procesando', $resumen['recibidas'], $resumen, $total);
                $resumen = DB::transaction(function () use ($filas, $evidencias, $endpoint, $fuente, $id, $inicio, $resumen, $desplazamiento, $ejecucionId) {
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

                    $resumen['revisadas'] += count($filas);
                    DB::table('importaciones_institucionales')->where('id', $id)
                        ->update(['resumen' => json_encode($resumen, JSON_THROW_ON_ERROR)]);

                    return $resumen;
                });
                $progreso?->__invoke('consultando', $resumen['recibidas'], $resumen, $total);
                // La primera página respeta el límite; no solicitar la siguiente en modo local limitado.
                if ($limite !== null) {
                    break;
                }
            }
            $estado = $resumen['con_incidencias'] ? 'con_incidencias' : 'ok';
            DB::transaction(function () use ($id, $ejecucionId, $estado, $resumen) {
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
                $evaluacion = app(AusenciasPendientes::class)->evaluar($importacion);
                DB::table('importaciones_institucionales')->where('id', $id)->update([
                    'estado' => $estado, 'resumen' => json_encode($resumen, JSON_THROW_ON_ERROR),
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
        DB::table('importaciones_institucionales')->where('id', $id)->where('estado', 'en_curso')->update([
            'parcial' => $limite !== null || $estado === 'cancelada',
            'estado' => $estado, 'resumen' => json_encode($resumen, JSON_THROW_ON_ERROR),
            'error' => $error, 'fecha_fin' => now(),
        ]);

        return ['id' => $id, 'origen' => $origen, 'estado' => $estado, 'parcial' => $limite !== null || $estado === 'cancelada', 'limite' => $limite, 'resumen' => $resumen, 'total' => $total, 'error' => $error,
            'evaluacion_ausencias' => DB::table('importaciones_institucionales')->where('id', $id)->value('evaluacion_ausencias')];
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
            // Incluye documentos locales anteriores a esta migración, sin fusionarlos a ciegas.
            $coincidencias = Contribuyente::where('cedula_normalizada', $cedula)
                ->orWhere(fn ($q) => $q->whereNull('cedula_normalizada')->whereNotNull('documento'))
                ->get()->filter(fn ($c) => $c->cedula_normalizada === $cedula || CedulaUruguaya::normalizar($c->documento, $validarVerificador) === $cedula);
            if ($coincidencias->count() > 1) {
                $incidencias[] = 'Hay varias personas locales con la misma cédula; se requiere revisión.';

                return $pendiente;
            }
            $persona = $coincidencias->first() ?? new Contribuyente;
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
