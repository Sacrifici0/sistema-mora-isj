<?php

declare(strict_types=1);

namespace App\Services\Sincronizacion;

use App\Events\AvanceSincronizacion;
use App\Integrations\Institucional\ImportacionCancelada;
use App\Jobs\SincronizarPendientes;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EjecucionesSincronizacion
{
    public const ACTIVOS = ['en_cola', 'en_curso', 'deteniendo'];

    public function detener(int $id, User $user): array
    {
        $this->modificar($id, function (array $fila) use ($user) {
            if ($fila['estado'] === 'deteniendo') {
                return $fila;
            }
            $enCola = $fila['estado'] === 'en_cola';
            $fila['estado'] = $enCola ? 'cancelada' : 'deteniendo';
            $fila['mensaje'] = $enCola ? 'Importación cancelada antes de comenzar.' : 'Deteniendo la importación. Se conservarán los lotes ya guardados.';
            if ($enCola) {
                $fila['fecha_fin'] = now()->toIso8601String();
                foreach ($fila['origenes'] as &$origen) {
                    $origen['estado'] = 'cancelada';
                }
            }
            app(Auditor::class)->registrar(Auditor::SINCRONIZAR, 'ejecucion_sincronizacion', $fila['id'],
                null, ['estado' => $fila['estado']], Auditor::EXITOSA, 'detener', $user->id);

            return $fila;
        });

        return $this->obtener($id);
    }

    public function comprobarActiva(int $id): void
    {
        if (DB::table('ejecuciones_sincronizacion')->where('id', $id)->value('estado') !== 'en_curso') {
            throw new ImportacionCancelada;
        }
    }

    public static function puedeVer(User $user): bool
    {
        return $user->estado === 'activo' && $user->tienePermiso('ver_sincronizacion');
    }

    public function iniciar(?User $user, ?int $limite = null, string $origen = 'ambos', ?string $periodo = null, ?CarbonImmutable $programadaPara = null, ?int $reintentoDe = null): array
    {
        abort_if($limite !== null && (! app()->environment('local') || $limite !== 10), 403,
            'La carga limitada de pendientes está disponible solo en desarrollo local.');
        $origenes = $origen === 'ambos' ? ['GeoPagos', 'SUCIVE'] : [$origen];
        $resultado = DB::transaction(function () use ($user, $limite, $origenes, $periodo, $programadaPara, $reintentoDe) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 3)');
            if ($periodo !== null && $reintentoDe === null) {
                $existente = DB::table('ejecuciones_sincronizacion')->where('periodo', $periodo)->whereNull('reintento_de_id')->first();
                if ($existente) {
                    return ['nueva' => false, 'ejecucion' => $this->serializar($existente)];
                }
            }
            $activa = DB::table('ejecuciones_sincronizacion')->whereIn('estado', self::ACTIVOS)->first();
            if ($activa) {
                return ['nueva' => false, 'ejecucion' => $this->serializar($activa)];
            }
            $id = DB::table('ejecuciones_sincronizacion')->insertGetId([
                'user_id' => $user?->id, 'estado' => 'en_cola', 'version' => 1, 'parcial' => $limite !== null,
                'disparo' => $user === null ? 'mensual' : ($reintentoDe !== null ? 'reintento' : 'manual'),
                'periodo' => $periodo, 'programada_para' => $programadaPara?->toIso8601String(), 'reintento_de_id' => $reintentoDe,
                'limite_por_origen' => $limite,
                'origenes' => json_encode(array_fill_keys($origenes, ['estado' => 'pendiente'])),
                'mensaje' => 'Esperando al trabajador de sincronización.',
                'fecha_inicio' => now(), 'vence_en' => now()->addMinutes(30),
            ]);
            // Cola de base de datos: la tarea y la ejecución se confirman juntas.
            SincronizarPendientes::dispatch($id)->onConnection('institucional')->onQueue('institucional');
            app(Auditor::class)->registrar(Auditor::SINCRONIZAR, 'ejecucion_sincronizacion', $id,
                null, ['alcance' => $limite === null ? 'completo' : 'limitado', 'limite_por_origen' => $limite, 'origenes' => $origenes,
                    'periodo' => $periodo, 'reintento_de_id' => $reintentoDe,
                    'responsable' => $user === null ? 'Sistema — programación mensual' : $user->name], Auditor::EXITOSA, 'iniciar', $user?->id, sistema: $user === null);

            return ['nueva' => true, 'ejecucion' => $this->obtener($id)];
        });
        if ($resultado['nueva']) {
            $this->emitir($resultado['ejecucion']);
        }

        return $resultado;
    }

    public function obtener(int $id): array
    {
        return $this->serializar(DB::table('ejecuciones_sincronizacion')->find($id));
    }

    public function reintentar(int $id, User $user): array
    {
        return DB::transaction(function () use ($id, $user) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 3)');
            $anterior = DB::table('ejecuciones_sincronizacion')->find($id);
            abort_unless($anterior, 404);
            if (! in_array($anterior->estado, ['error', 'cancelada'], true)
                || DB::table('ejecuciones_sincronizacion')->where('reintento_de_id', $id)->exists()) {
                throw ValidationException::withMessages(['ejecucion' => 'La ejecución no admite otro reintento. Revisá su resultado más reciente.']);
            }
            $origenes = array_keys(array_filter(json_decode($anterior->origenes, true),
                fn ($origen) => ! in_array($origen['estado'], ['ok', 'con_incidencias'], true)));
            if ($origenes === []) {
                throw ValidationException::withMessages(['ejecucion' => 'No hay orígenes fallidos o pendientes para reintentar.']);
            }

            return $this->iniciar($user, $anterior->limite_por_origen, count($origenes) === 2 ? 'ambos' : $origenes[0],
                $anterior->periodo, $anterior->programada_para ? CarbonImmutable::parse($anterior->programada_para) : null, $id);
        });
    }

    public function historial(): array
    {
        return DB::table('ejecuciones_sincronizacion')->orderByDesc('id')->limit(20)->get()
            ->map(fn ($fila) => $this->serializar($fila))->all();
    }

    public function comenzar(int $id): bool
    {
        $cambio = DB::table('ejecuciones_sincronizacion')->where('id', $id)->where('estado', 'en_cola')
            ->where('vence_en', '>', now())->update([
                'estado' => 'en_curso', 'version' => DB::raw('version + 1'),
                'procesamiento_inicio' => now(),
                'mensaje' => 'Iniciando la consulta institucional.', 'vence_en' => now()->addMinutes(15),
            ]);
        if ($cambio) {
            $this->emitir($this->obtener($id));
        }

        return (bool) $cambio;
    }

    public function avance(int $id, string $origen, array $datos): void
    {
        $this->modificar($id, function (array $fila) use ($origen, $datos) {
            if ($fila['estado'] === 'deteniendo') {
                return $fila;
            }
            $fila['origenes'][$origen] = $datos;
            $fila['mensaje'] = match ($datos['estado']) {
                'consultando' => "Consultando pendientes de {$origen}.",
                'procesando' => "Procesando la página de {$origen}.",
                default => "Finalizó el procesamiento de {$origen}.",
            };

            return $fila;
        });
    }

    public function finalizar(int $id, ?string $error = null, bool $soloVencida = false): void
    {
        $this->modificar($id, function (array $fila) use ($error) {
            if ($fila['estado'] === 'deteniendo') {
                $fila['estado'] = 'cancelada';
                $fila['parcial'] = true;
                $fila['mensaje'] = 'Importación cancelada con resultados parciales. Se conservaron los lotes ya guardados.';
                $fila['fecha_fin'] = now()->toIso8601String();
                foreach ($fila['origenes'] as $nombre => &$origen) {
                    $guardada = DB::table('importaciones_institucionales as i')->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
                        ->where('i.ejecucion_id', $fila['id'])->where('f.nombre', $nombre)->orderByDesc('i.id')->select('i.*')->first();
                    if ($guardada) {
                        $origen = [...$origen, 'estado' => $guardada->estado === 'en_curso' ? 'cancelada' : $guardada->estado,
                            'evaluacion_ausencias' => $guardada->evaluacion_ausencias,
                            'resumen' => $guardada->resumen ? json_decode($guardada->resumen, true) : null, 'error' => $guardada->error];
                    } else {
                        $origen['estado'] = 'cancelada';
                    }
                }
                DB::table('importaciones_institucionales')->where('ejecucion_id', $fila['id'])->where('estado', 'en_curso')
                    ->update(['estado' => 'cancelada', 'parcial' => true, 'fecha_fin' => now()]);

                return $fila;
            }
            $estados = array_column($fila['origenes'], 'estado');
            $fila['estado'] = $error !== null || in_array('error', $estados, true) ? 'error'
                : (in_array('con_incidencias', $estados, true) ? 'con_incidencias' : 'ok');
            $fila['mensaje'] = $error ?? match ($fila['estado']) {
                'ok' => 'Importación de pendientes completada.',
                'con_incidencias' => 'Importación de pendientes completada con registros que requieren revisión.',
                default => 'La importación terminó con errores. Revisá el resultado de cada origen.',
            };
            $fila['fecha_fin'] = now()->toIso8601String();
            if ($error !== null) {
                foreach ($fila['origenes'] as $nombre => &$origen) {
                    if (! in_array($origen['estado'], ['ok', 'con_incidencias', 'error'], true)) {
                        $guardada = DB::table('importaciones_institucionales as i')->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
                            ->where('i.ejecucion_id', $fila['id'])->where('f.nombre', $nombre)->orderByDesc('i.id')->select('i.*')->first();
                        $origen = $guardada && $guardada->estado !== 'en_curso'
                            ? ['estado' => $guardada->estado, 'resumen' => json_decode($guardada->resumen, true), 'error' => $guardada->error,
                                'evaluacion_ausencias' => $guardada->evaluacion_ausencias]
                            : ['estado' => 'error', 'error' => $error,
                                'resumen' => $guardada?->resumen ? json_decode($guardada->resumen, true) : null];
                    }
                }
                DB::table('importaciones_institucionales')->where('ejecucion_id', $fila['id'])->where('estado', 'en_curso')
                    ->update(['estado' => 'error', 'error' => $error, 'fecha_fin' => now()]);
            }

            return $fila;
        }, $soloVencida);
    }

    public function recuperarInterrumpidas(): int
    {
        $ids = DB::table('ejecuciones_sincronizacion')->whereIn('estado', self::ACTIVOS)->where('vence_en', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            $this->finalizar($id, 'La ejecución se interrumpió o superó el tiempo de espera. Podés iniciar una nueva importación.', true);
        }

        return $ids->count();
    }

    private function modificar(int $id, callable $cambio, bool $soloVencida = false): void
    {
        $resultado = DB::transaction(function () use ($id, $cambio, $soloVencida) {
            $registro = DB::table('ejecuciones_sincronizacion')->where('id', $id)->lockForUpdate()->first();
            if (! $registro || ! in_array($registro->estado, self::ACTIVOS, true)) {
                return null;
            }
            if ($soloVencida && CarbonImmutable::parse($registro->vence_en)->isFuture()) {
                return null;
            }
            $fila = $cambio($this->serializar($registro));
            DB::table('ejecuciones_sincronizacion')->where('id', $id)->update([
                'origenes' => json_encode($fila['origenes'], JSON_THROW_ON_ERROR), 'estado' => $fila['estado'],
                'mensaje' => $fila['mensaje'], 'fecha_fin' => $fila['fecha_fin'], 'version' => $registro->version + 1,
                'parcial' => $fila['parcial'],
                'vence_en' => now()->addMinutes(15),
            ]);
            if ($fila['fecha_fin'] !== null) {
                app(Auditor::class)->registrar(Auditor::SINCRONIZAR, 'ejecucion_sincronizacion', $id,
                    null, ['estado' => $fila['estado']], $fila['estado'] === 'error' ? Auditor::FALLIDA : Auditor::EXITOSA,
                    'finalizar', $registro->user_id, sistema: $registro->disparo === 'mensual');
            }

            return $this->obtener($id);
        });
        if ($resultado !== null) {
            $this->emitir($resultado);
        }
    }

    private function serializar(object $fila): array
    {
        return [
            'id' => $fila->id, 'version' => $fila->version, 'estado' => $fila->estado,
            'disparo' => $fila->disparo, 'periodo' => $fila->periodo, 'programada_para' => $fila->programada_para,
            'procesamiento_inicio' => $fila->procesamiento_inicio, 'reintento_de_id' => $fila->reintento_de_id,
            'responsable' => $fila->disparo === 'mensual' ? 'Sistema — programación mensual' : 'Usuario',
            'origenes' => json_decode($fila->origenes, true), 'mensaje' => $fila->mensaje,
            'fecha_inicio' => $fila->fecha_inicio, 'fecha_fin' => $fila->fecha_fin,
            'parcial' => (bool) $fila->parcial,
            'limite_por_origen' => $fila->limite_por_origen ?? ($fila->parcial && $fila->estado !== 'cancelada' ? 100 : null),
        ];
    }

    private function emitir(array $ejecucion): void
    {
        try {
            event(new AvanceSincronizacion($ejecucion));
        } catch (\Throwable) {
            // El estado persistido permite recuperarse si Reverb está temporalmente caído.
            Log::warning('No se pudo publicar el avance de sincronización.', ['ejecucion_id' => $ejecucion['id']]);
        }
    }
}
