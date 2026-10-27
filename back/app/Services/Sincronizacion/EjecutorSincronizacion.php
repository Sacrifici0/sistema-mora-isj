<?php

declare(strict_types=1);

namespace App\Services\Sincronizacion;

use App\Integrations\Institucional\ClienteInstitucional;
use App\Integrations\Institucional\ErrorInstitucional;
use App\Integrations\Institucional\Importacion\ImportadorInstitucional;
use App\Integrations\Institucional\Importacion\RegistroInvalido;
use App\Integrations\Institucional\Importacion\ResultadoAplicacion;
use App\Models\ErrorSincronizacion;
use App\Models\Fuente;
use App\Models\RegistroOrigen;
use App\Models\Sincronizacion;
use App\Services\Auditoria\Auditor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Orquesta una sincronización completa con la API institucional (GM-44):
 * una fila de sincronizaciones por endpoint, una transacción por página,
 * deduplicación por clave y hash, y ningún borrado (INT-04, INT-05).
 * Nunca guarda el cuerpo de una respuesta ni los datos de la fila (INT-07, INT-09).
 */
final class EjecutorSincronizacion
{
    public const LOCK = 'sincronizacion-institucional';

    private const DURACION_LOCK = 3 * 60 * 60; // segundos

    private const POR_PAGINA = 1000;

    private const MAXIMO_ERRORES_GUARDADOS = 1000; // por endpoint; se siguen contando pero no se insertan

    public function __construct(
        private readonly ClienteInstitucional $cliente,
        private readonly Auditor $auditor,
    ) {}

    /** @return list<ImportadorInstitucional> */
    public function importadores(): array
    {
        return array_map(fn (string $clase) => app($clase), config('sincronizacion.importadores', []));
    }

    public function enCurso(): bool
    {
        $lock = Cache::lock(self::LOCK, self::DURACION_LOCK);
        if ($lock->get()) {
            $lock->release();

            return false;
        }

        return true;
    }

    public function ejecutar(string $ejecucionId, string $disparo, ?int $userId): void
    {
        $lock = Cache::lock(self::LOCK, self::DURACION_LOCK);
        if (! $lock->get()) {
            throw new SincronizacionEnCurso;
        }

        try {
            $this->marcarInterrumpidas();
            foreach ($this->importadores() as $importador) {
                $this->ejecutarEndpoint($importador, $ejecucionId, $disparo, $userId);
            }
        } finally {
            $lock->release();
        }
    }

    private function marcarInterrumpidas(): void
    {
        // Con el lock tomado, cualquier corrida completa en_curso quedó huérfana (se cayó el worker).
        Sincronizacion::where('tipo', Sincronizacion::COMPLETA)
            ->where('estado', Sincronizacion::EN_CURSO)
            ->update([
                'estado' => Sincronizacion::INTERRUMPIDA,
                'fecha_fin' => now(),
                'detalle_error' => 'La ejecución se interrumpió antes de terminar.',
            ]);
    }

    private function ejecutarEndpoint(ImportadorInstitucional $importador, string $ejecucionId, string $disparo, ?int $userId): void
    {
        $fuenteId = Fuente::firstOrCreate(['nombre' => $importador->fuente()], ['tipo' => 'externa'])->id;
        $sincronizacion = Sincronizacion::create([
            'ejecucion_id' => $ejecucionId,
            'tipo' => Sincronizacion::COMPLETA,
            'disparo' => $disparo,
            'user_id' => $userId,
            'fuente_id' => $fuenteId,
            'endpoint' => $importador->endpoint(),
            'estado' => Sincronizacion::EN_CURSO,
            'fecha_inicio' => now(),
        ]);

        $contadores = [
            'cantidad_registros' => 0,
            'cantidad_errores' => 0,
            'cantidad_creados' => 0,
            'cantidad_actualizados' => 0,
            'cantidad_sin_cambios' => 0,
            'cantidad_duplicados' => 0,
            'cantidad_ausentes' => 0,
        ];

        $completo = false;
        $paginasAplicadas = 0;
        $clavesIlegibles = 0;
        $detalle = null;
        $numero = 0;

        try {
            foreach ($this->cliente->paginas($importador->endpoint(), $importador->filtros(), self::POR_PAGINA) as $filas) {
                $numero++;
                DB::transaction(function () use ($importador, $sincronizacion, $fuenteId, $filas, $numero, &$contadores, &$clavesIlegibles) {
                    $this->procesarPagina($importador, $sincronizacion, $fuenteId, $filas, $numero, $contadores, $clavesIlegibles);
                });
                $paginasAplicadas++;
                $sincronizacion->update($contadores); // avance visible para el dashboard
            }
            $completo = true;
        } catch (Throwable $e) {
            $error = ErrorInstitucional::describir($e);
            $detalle = $error['detalle'];
            $this->guardarError($sincronizacion, $contadores, $error['tipo'], null, $numero + 1, $error['mensaje']);
            if ($error['status'] === 500) {
                report($e);
            }
        }

        if ($completo && $clavesIlegibles === 0) {
            $contadores['cantidad_ausentes'] = $this->marcarAusentes($sincronizacion, $fuenteId);
        }

        $estado = match (true) {
            $completo && $contadores['cantidad_errores'] === 0 => Sincronizacion::OK,
            $completo || $paginasAplicadas > 0 => Sincronizacion::PARCIAL,
            default => Sincronizacion::ERROR,
        };

        $sincronizacion->update([...$contadores, 'estado' => $estado, 'fecha_fin' => now(), 'detalle_error' => $detalle]);

        $this->auditor->registrar(
            Auditor::SINCRONIZAR,
            'sincronizacion',
            $sincronizacion->id,
            null,
            [
                'endpoint' => $importador->endpoint(),
                'estado' => $estado,
                'cantidad_registros' => $contadores['cantidad_registros'],
                'cantidad_errores' => $contadores['cantidad_errores'],
                'detalle_error' => $detalle,
            ],
            $estado === Sincronizacion::OK ? Auditor::EXITOSA : Auditor::FALLIDA,
            'ejecutar',
            $userId
        );
    }

    private function procesarPagina(
        ImportadorInstitucional $importador,
        Sincronizacion $sincronizacion,
        int $fuenteId,
        array $filas,
        int $numero,
        array &$contadores,
        int &$clavesIlegibles
    ): void {
        $contadores['cantidad_registros'] += count($filas);

        // Primera pasada: calcular claves.
        $claves = [];
        foreach ($filas as $indice => $fila) {
            try {
                $claves[$indice] = $importador->clave($fila);
            } catch (RegistroInvalido $e) {
                $clavesIlegibles++;
                $this->guardarError($sincronizacion, $contadores, ErrorSincronizacion::REGISTRO, null, $numero, $e->getMessage());
            }
        }

        $existentes = RegistroOrigen::where('fuente_id', $fuenteId)
            ->where('endpoint', $importador->endpoint())
            ->whereIn('clave', array_values(array_unique($claves)))
            ->get()
            ->keyBy('clave');

        $vistasEnPagina = [];
        $sinCambios = [];

        foreach ($claves as $indice => $clave) {
            $existente = $existentes->get($clave);

            // Duplicado: la clave ya apareció en esta misma corrida (en esta página o en una anterior).
            if (isset($vistasEnPagina[$clave]) || ($existente && (int) $existente->ultima_sincronizacion_id === $sincronizacion->id)) {
                $contadores['cantidad_duplicados']++;
                $this->guardarError(
                    $sincronizacion,
                    $contadores,
                    ErrorSincronizacion::DUPLICADO,
                    $clave,
                    $numero,
                    'La clave llegó repetida en la misma sincronización; se aplicó solo la primera aparición.'
                );

                continue;
            }

            $vistasEnPagina[$clave] = true;

            try {
                $normalizado = $importador->normalizar($filas[$indice]);
                $hash = $this->hash($normalizado);

                if ($existente && $existente->hash === $hash) {
                    $sinCambios[] = $existente->id;
                    $contadores['cantidad_sin_cambios']++;

                    continue;
                }

                // Savepoint: si aplicar() falla, se revierte solo este registro.
                $resultado = DB::transaction(fn () => $importador->aplicar($normalizado));

                $this->guardarOrigen($existente, $resultado, $sincronizacion, $fuenteId, $importador->endpoint(), $clave, $hash);
                $contadores[$resultado->creado ? 'cantidad_creados' : 'cantidad_actualizados']++;
            } catch (RegistroInvalido $e) {
                $this->guardarError($sincronizacion, $contadores, ErrorSincronizacion::REGISTRO, $clave, $numero, $e->getMessage());
                // Llegó aunque sea inválido: no debe figurar como ausente.
                if ($existente) {
                    $sinCambios[] = $existente->id;
                }
            } catch (Throwable $e) {
                report($e);
                $this->guardarError(
                    $sincronizacion,
                    $contadores,
                    ErrorSincronizacion::REGISTRO,
                    $clave,
                    $numero,
                    'No se pudo procesar el registro.'
                );
                if ($existente) {
                    $sinCambios[] = $existente->id;
                }
            }
        }

        if ($sinCambios !== []) {
            foreach (array_chunk($sinCambios, 1000) as $ids) {
                RegistroOrigen::whereIn('id', $ids)->update([
                    'ultima_sincronizacion_id' => $sincronizacion->id,
                    'visto_en' => now(),
                    'ausente_desde' => null,
                ]);
            }
        }
    }

    private function guardarOrigen(
        ?RegistroOrigen $existente,
        ResultadoAplicacion $resultado,
        Sincronizacion $sincronizacion,
        int $fuenteId,
        string $endpoint,
        string $clave,
        string $hash
    ): void {
        $datos = [
            'hash' => $hash,
            'entidad' => $resultado->entidad,
            'entidad_id' => $resultado->entidadId,
            'ultima_sincronizacion_id' => $sincronizacion->id,
            'visto_en' => now(),
            'ausente_desde' => null,
        ];

        if ($existente) {
            $existente->update($datos);

            return;
        }

        RegistroOrigen::create([
            ...$datos,
            'fuente_id' => $fuenteId,
            'endpoint' => $endpoint,
            'clave' => $clave,
            'primera_sincronizacion_id' => $sincronizacion->id,
        ]);
    }

    private function marcarAusentes(Sincronizacion $sincronizacion, int $fuenteId): int
    {
        // No se borra ni se infiere la causa (INT-05): solo se marca desde cuándo falta.
        return RegistroOrigen::where('fuente_id', $fuenteId)
            ->where('endpoint', $sincronizacion->endpoint)
            ->where('ultima_sincronizacion_id', '!=', $sincronizacion->id)
            ->whereNull('ausente_desde')
            ->update(['ausente_desde' => now()]);
    }

    private function guardarError(
        Sincronizacion $sincronizacion,
        array &$contadores,
        string $tipo,
        ?string $clave,
        ?int $pagina,
        string $mensaje
    ): void {
        $contadores['cantidad_errores']++;
        if ($contadores['cantidad_errores'] > self::MAXIMO_ERRORES_GUARDADOS) {
            return;
        }

        ErrorSincronizacion::create([
            'sincronizacion_id' => $sincronizacion->id,
            'tipo' => $tipo,
            'clave' => $clave,
            'pagina' => $pagina,
            'mensaje' => $mensaje,
        ]);
    }

    private function hash(array $normalizado): string
    {
        return hash('sha256', json_encode($this->ordenar($normalizado), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function ordenar(array $valor): array
    {
        // Mismo hash sin importar el orden de las claves.
        if (! array_is_list($valor)) {
            ksort($valor);
        }

        return array_map(fn ($v) => is_array($v) ? $this->ordenar($v) : $v, $valor);
    }
}
