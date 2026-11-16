<?php

namespace App\Services\Sincronizacion;

use App\Events\AvanceCobros;
use App\Jobs\SincronizarDiaCobros;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EjecucionesCobros
{
    public const ACTIVOS = ['en_cola', 'en_curso'];

    public function ultimaCargaPrueba(): ?int
    {
        return DB::table('ejecuciones_sincronizacion')->where('limite_por_origen', 10)
            ->where('parcial', true)->whereIn('estado', ['ok', 'con_incidencias'])
            ->orderByDesc('id')->value('id');
    }

    public static function completo(array $tarea): bool
    {
        return in_array($tarea['estado'], ['ok', 'con_incidencias'], true)
            && isset($tarea['resumen']['rechazadas']) && $tarea['resumen']['rechazadas'] === 0
            && ! ($tarea['provisional'] ?? true);
    }

    private function diasIncorporados(string $origen): array
    {
        $dias = [];
        $filas = DB::table('importaciones_cobros as i')->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
            ->where('f.nombre', $origen)->orderBy('i.id')->get(['i.*']);
        foreach ($filas as $fila) {
            // Solo ventanas diarias sin filtros de entidades acreditan cobertura.
            $parametros = json_decode($fila->parametros, true);
            if ($fila->fecha_hasta !== CarbonImmutable::parse($fila->fecha_desde)->addDay()->toDateString()
                || array_diff(array_keys($parametros), ['fecha_desde', 'fecha_hasta', 'per_page', 'include_total', 'page'])) {
                continue;
            }
            $dias[$fila->fecha_desde] = self::completo(['estado' => $fila->estado,
                'provisional' => (bool) $fila->provisional, 'resumen' => json_decode($fila->resumen ?? '{}', true)]);
        }
        ksort($dias);

        return $dias;
    }

    public function cobertura(): array
    {
        $hoy = CarbonImmutable::today('America/Montevideo');
        $salida = [];
        foreach (['GeoPagos', 'SUCIVE'] as $origen) {
            $dias = $this->diasIncorporados($origen);
            $desde = array_key_first($dias);
            $contigua = $desde;
            $pendientes = 0;
            if ($desde) {
                for ($dia = CarbonImmutable::parse($desde); $dia->toDateString() < $hoy->toDateString(); $dia = $dia->addDay()) {
                    $fecha = $dia->toDateString();
                    if (! ($dias[$fecha] ?? false)) {
                        $pendientes++;
                    } elseif ($contigua === $fecha) {
                        $contigua = $dia->addDay()->toDateString();
                    }
                }
            }
            $salida[] = ['origen' => $origen, 'desde' => $desde,
                'hasta_exclusivo' => $contigua === $desde ? null : $contigua, 'dias_pendientes' => $pendientes];
        }

        return $salida;
    }

    public function iniciar(User $user, array $datos): array
    {
        $resultado = DB::transaction(function () use ($user, $datos) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 6)');
            $activa = DB::table('ejecuciones_cobros')->whereIn('estado', self::ACTIVOS)->first();
            if ($activa) {
                return ['nueva' => false, 'ejecucion' => $this->serializar($activa)];
            }
            $tareas = $this->planificar($datos);
            if (! $tareas) {
                throw ValidationException::withMessages(['modo' => $datos['modo'] === 'cartera'
                    ? 'La carga de prueba seleccionada no tiene pendientes importados para este origen.'
                    : 'No hay períodos pendientes para reintentar.']);
            }
            if (! isset($tareas[0]['filtros']) && (count($tareas) > 732 || max(array_count_values(array_column($tareas, 'origen'))) > 366)) {
                throw ValidationException::withMessages(['desde' => 'El período supera 366 días por origen. Importá intervalos más pequeños.']);
            }
            $id = DB::table('ejecuciones_cobros')->insertGetId([
                'user_id' => $user->id, 'modo' => $datos['modo'], 'estado' => 'en_cola',
                'dias_reconsulta' => $datos['dias_reconsulta'] ?? 3, 'tareas' => json_encode($tareas),
                'mensaje' => 'Esperando al trabajador de cobros.', 'fecha_inicio' => now(), 'vence_en' => now()->addMinutes(30),
            ]);
            SincronizarDiaCobros::dispatch($id, 0)->onConnection('institucional')->onQueue('institucional');
            app(Auditor::class)->registrar(Auditor::SINCRONIZAR, 'ejecucion_cobros', $id, null,
                ['modo' => $datos['modo'], 'periodos' => count($tareas)], Auditor::EXITOSA, 'iniciar', $user->id);

            return ['nueva' => true, 'ejecucion' => $this->obtener($id)];
        });
        if ($resultado['nueva']) {
            $this->emitir($resultado['ejecucion']);
        }

        return $resultado;
    }

    private function planificar(array $datos): array
    {
        $tareas = [];
        if ($datos['modo'] === 'cartera') {
            $carga = DB::table('ejecuciones_sincronizacion')->where('id', $datos['carga_prueba_id'] ?? null)
                ->where('limite_por_origen', 10)->where('parcial', true)
                ->whereIn('estado', ['ok', 'con_incidencias'])->first();
            if (! $carga) {
                throw ValidationException::withMessages(['carga_prueba_id' => 'Seleccioná una carga de prueba de 10 pendientes por origen que haya finalizado.']);
            }
            $hasta = CarbonImmutable::tomorrow('America/Montevideo')->toDateString();
            $registros = DB::table('observaciones_institucionales as o')
                ->join('versiones_pendientes_institucionales as v', 'v.id', '=', 'o.version_id')
                ->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')
                ->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
                ->where('i.ejecucion_id', $carga->id)->where('i.limite', 10)->where('i.parcial', true)
                ->whereNotNull('o.padron_id')->whereNotNull('o.deuda_id')
                ->whereIn('o.resultado', ['creadas', 'actualizadas', 'sin_cambios'])
                ->whereIn('f.nombre', $datos['origen'] === 'ambos' ? ['GeoPagos', 'SUCIVE'] : [$datos['origen']])
                ->orderBy('o.id')->get(['v.datos', 'o.cm', 'f.nombre']);
            $vistos = [];
            foreach ($registros as $registro) {
                $fila = json_decode($registro->datos, true);
                if (isset($vistos[$registro->nombre][$registro->cm]) || count($vistos[$registro->nombre] ?? []) >= 10
                    || ($fila['DEUDA_DESDE'] ?? $hasta) >= $hasta) {
                    continue;
                }
                $vistos[$registro->nombre][$registro->cm] = true;
                $filtros = ['cm' => $registro->cm];
                if (isset($fila['NUMERO_PADRON']) && trim((string) $fila['NUMERO_PADRON']) !== '') {
                    $filtros['numero_padron'] = (string) $fila['NUMERO_PADRON'];
                }
                $tareas[] = ['origen' => $registro->nombre, 'desde' => $fila['DEUDA_DESDE'], 'hasta' => $hasta,
                    'carga_prueba_id' => $carga->id, 'filtros' => $filtros, 'estado' => 'pendiente'];
            }

            return $tareas;
        }
        if ($datos['modo'] === 'reintentar') {
            $anterior = DB::table('ejecuciones_cobros')->find($datos['ejecucion_id']);
            abort_unless($anterior, 404);
            $incorporados = [];
            foreach (json_decode($anterior->tareas, true) as $tarea) {
                if (isset($tarea['filtros'])) {
                    if (! self::completo($tarea)) {
                        $tareas[] = array_intersect_key($tarea, array_flip(['origen', 'desde', 'hasta', 'filtros', 'carga_prueba_id'])) + ['estado' => 'pendiente'];
                    }

                    continue;
                }
                $incorporados[$tarea['origen']] ??= $this->diasIncorporados($tarea['origen']);
                if (! self::completo($tarea) && ! ($incorporados[$tarea['origen']][$tarea['desde']] ?? false)) {
                    $tareas[] = array_intersect_key($tarea, array_flip(['origen', 'desde', 'hasta'])) + ['estado' => 'pendiente'];
                }
            }

            return $tareas;
        }
        $hoy = CarbonImmutable::today('America/Montevideo');
        foreach ($datos['origen'] === 'ambos' ? ['GeoPagos', 'SUCIVE'] : [$datos['origen']] as $origen) {
            $dias = $this->diasIncorporados($origen);
            $desde = $datos['modo'] === 'manual' ? $datos['desde'] : (array_key_first($dias) ?? $hoy->subDays(30)->toDateString());
            $hasta = $datos['modo'] === 'manual' ? $datos['hasta'] : $hoy->addDay()->toDateString();
            $reconsulta = $hoy->subDays($datos['dias_reconsulta'] ?? 3)->toDateString();
            for ($dia = CarbonImmutable::parse($desde); $dia->toDateString() < $hasta; $dia = $dia->addDay()) {
                if ($datos['modo'] === 'manual' || ! ($dias[$dia->toDateString()] ?? false) || $dia->toDateString() >= $reconsulta) {
                    $tareas[] = ['origen' => $origen, 'desde' => $dia->toDateString(), 'hasta' => $dia->addDay()->toDateString(), 'estado' => 'pendiente'];
                    if (count($tareas) > 732) {
                        break 2;
                    }
                }
            }
        }

        return $tareas;
    }

    public function obtener(int $id): array
    {
        return $this->serializar(DB::table('ejecuciones_cobros')->find($id));
    }

    public function historial(): array
    {
        return DB::table('ejecuciones_cobros')->orderByDesc('id')->limit(20)->get()->map(fn ($r) => $this->serializar($r))->all();
    }

    public function comenzar(int $id, int $indice): ?array
    {
        $resultado = DB::transaction(function () use ($id, $indice) {
            $r = DB::table('ejecuciones_cobros')->where('id', $id)->lockForUpdate()->first();
            if (! $r || ! in_array($r->estado, self::ACTIVOS, true) || CarbonImmutable::parse($r->vence_en)->isPast()) {
                return null;
            }
            $tareas = json_decode($r->tareas, true);
            if (($tareas[$indice]['estado'] ?? null) !== 'pendiente') {
                return null;
            }
            $tareas[$indice]['estado'] = 'en_curso';
            $this->guardarEstado($r, $tareas, 'en_curso', 'Consultando cobros de '.$tareas[$indice]['origen'].' del '.$tareas[$indice]['desde'].'.');

            return $tareas[$indice] + ['user_id' => $r->user_id];
        });
        if ($resultado) {
            $this->emitir($this->obtener($id));
        }

        return $resultado;
    }

    /** Se invoca también dentro de la transacción de proyección para excluir recuperaciones simultáneas. */
    public function verificar(int $id, int $indice): void
    {
        $r = DB::table('ejecuciones_cobros')->where('id', $id)->lockForUpdate()->first();
        if (! $r || $r->estado !== 'en_curso' || CarbonImmutable::parse($r->vence_en)->isPast()
            || (json_decode($r->tareas, true)[$indice]['estado'] ?? null) !== 'en_curso') {
            throw new \RuntimeException('La ejecución ya no está activa.');
        }
    }

    public function avance(int $id, int $indice, int $importacion, array $resumen): void
    {
        DB::transaction(function () use ($id, $indice, $importacion, $resumen) {
            $this->verificar($id, $indice);
            $r = DB::table('ejecuciones_cobros')->find($id);
            $tareas = json_decode($r->tareas, true);
            $tareas[$indice]['importacion_id'] = $importacion;
            $tareas[$indice]['resumen'] = $resumen;
            $this->guardarEstado($r, $tareas, 'en_curso', 'Recibidas '.$resumen['recibidas'].' filas de '.$tareas[$indice]['origen'].' del '.$tareas[$indice]['desde'].'.');
        });
        $this->emitir($this->obtener($id));
    }

    public function terminarTarea(int $id, int $indice, array $resultado): void
    {
        DB::transaction(function () use ($id, $indice, $resultado) {
            $r = DB::table('ejecuciones_cobros')->where('id', $id)->lockForUpdate()->first();
            if (! $r || ! in_array($r->estado, self::ACTIVOS, true)) {
                return;
            }
            $tareas = json_decode($r->tareas, true);
            if (($tareas[$indice]['estado'] ?? null) !== 'en_curso') {
                return;
            }
            $tareas[$indice] = [...$tareas[$indice], ...$resultado];
            $siguiente = null;
            foreach ($tareas as $posicion => $tarea) {
                if ($tarea['estado'] === 'pendiente') {
                    $siguiente = $posicion;
                    break;
                }
            }
            $estado = $siguiente !== null ? 'en_curso' : (in_array('error', array_column($tareas, 'estado'), true) ? 'error'
                : (in_array('con_incidencias', array_column($tareas, 'estado'), true) ? 'con_incidencias' : 'ok'));
            $this->guardarEstado($r, $tareas, $estado, $siguiente !== null ? 'Consulta procesada. Esperando la siguiente.' : 'Importación de cobros finalizada. Revisá el resultado de cada período.', $siguiente !== null ? 30 : 10);
            if ($siguiente !== null) {
                SincronizarDiaCobros::dispatch($id, $siguiente)->onConnection('institucional')->onQueue('institucional');
            }
        });
        $this->emitir($this->obtener($id));
    }

    public function interrumpir(int $id, string $mensaje, bool $soloVencida = false): void
    {
        DB::transaction(function () use ($id, $mensaje, $soloVencida) {
            $r = DB::table('ejecuciones_cobros')->where('id', $id)->lockForUpdate()->first();
            if (! $r || ! in_array($r->estado, self::ACTIVOS, true) || ($soloVencida && CarbonImmutable::parse($r->vence_en)->isFuture())) {
                return;
            }
            $tareas = json_decode($r->tareas, true);
            foreach ($tareas as &$tarea) {
                if (in_array($tarea['estado'], ['pendiente', 'en_curso'], true)) {
                    $consulta = DB::table('importaciones_cobros as i')->join('fuentes as f', 'f.id', '=', 'i.fuente_id')
                        ->where('i.ejecucion_id', $id)->where('f.nombre', $tarea['origen'])->where('i.fecha_desde', $tarea['desde'])
                        ->where('i.fecha_hasta', $tarea['hasta']);
                    if (isset($tarea['filtros'])) {
                        foreach ($tarea['filtros'] as $campo => $valor) {
                            $consulta->where('i.parametros->'.$campo, $valor);
                        }
                    }
                    $i = $consulta->orderByDesc('i.id')->select('i.*')->first();
                    $tarea = [...$tarea, 'estado' => $i && $i->estado !== 'en_curso' ? $i->estado : 'error',
                        'error' => $i && $i->estado !== 'en_curso' ? $i->error : $mensaje,
                        'resumen' => $i ? json_decode($i->resumen ?? '{}', true) : null,
                        'provisional' => $i ? (bool) $i->provisional : false, 'importacion_id' => $i?->id];
                }
            }
            DB::table('importaciones_cobros')->where('ejecucion_id', $id)->where('estado', 'en_curso')
                ->update(['estado' => 'error', 'error' => $mensaje, 'fecha_fin' => now()]);
            $this->guardarEstado($r, $tareas, 'error', $mensaje);
        });
        $this->emitir($this->obtener($id));
    }

    public function recuperarInterrumpidas(): int
    {
        $ids = DB::table('ejecuciones_cobros')->whereIn('estado', self::ACTIVOS)->where('vence_en', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            $this->interrumpir($id, 'La ejecución se interrumpió. Podés reintentar los períodos pendientes.', true);
        }

        return $ids->count();
    }

    private function guardarEstado(object $r, array $tareas, string $estado, string $mensaje, int $minutos = 10): void
    {
        $final = ! in_array($estado, self::ACTIVOS, true);
        DB::table('ejecuciones_cobros')->where('id', $r->id)->update([
            'tareas' => json_encode($tareas), 'estado' => $estado, 'mensaje' => $mensaje, 'version' => $r->version + 1,
            'vence_en' => now()->addMinutes($minutos), 'fecha_fin' => $final ? now() : null,
        ]);
        if ($final) {
            app(Auditor::class)->registrar(Auditor::SINCRONIZAR, 'ejecucion_cobros', $r->id, null,
                ['estado' => $estado], $estado === 'error' ? Auditor::FALLIDA : Auditor::EXITOSA, 'finalizar', $r->user_id);
        }
    }

    private function serializar(object $r): array
    {
        return ['id' => $r->id, 'version' => $r->version, 'estado' => $r->estado, 'modo' => $r->modo,
            'mensaje' => $r->mensaje, 'fecha_inicio' => $r->fecha_inicio, 'fecha_fin' => $r->fecha_fin,
            'dias_reconsulta' => $r->dias_reconsulta, 'tareas' => json_decode($r->tareas, true)];
    }

    private function emitir(array $ejecucion): void
    {
        try {
            if (! in_array($ejecucion['estado'], self::ACTIVOS, true)) {
                $ejecucion['cobertura'] = $this->cobertura();
            }
            // Reverb limita el tamaño de cada mensaje; los períodos largos viajan
            // en fragmentos versionados y el cliente aplica solo snapshots completos.
            $partes = array_chunk($ejecucion['tareas'], 10);
            foreach ($partes as $indice => $tareas) {
                event(new AvanceCobros([...$ejecucion, 'tareas' => $tareas], $indice, count($partes)));
            }
        } catch (\Throwable) {
            Log::warning('No se pudo publicar el avance de cobros.', ['ejecucion_id' => $ejecucion['id']]);
        }
    }
}
