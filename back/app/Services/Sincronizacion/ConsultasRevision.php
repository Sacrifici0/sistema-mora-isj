<?php

declare(strict_types=1);

namespace App\Services\Sincronizacion;

use App\Integrations\Institucional\ImportadorCobros;
use App\Jobs\ConsultarCobrosRevision;
use App\Services\Auditoria\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConsultasRevision
{
    public function solicitar(int $revisionId, ?int $usuarioId = null): int
    {
        return DB::transaction(function () use ($revisionId, $usuarioId) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $caso = $this->caso($revisionId);
            if (! $this->vigente($caso)) {
                throw ValidationException::withMessages(['revision' => 'El caso debe estar abierto y la deuda debe seguir ausente para consultar sus cobros.']);
            }
            $activa = DB::table('consultas_revision')->where('revision_id', $revisionId)->whereIn('estado', ['en_cola', 'en_curso'])->first();
            if ($activa) {
                return $activa->id;
            }
            $id = DB::table('consultas_revision')->insertGetId([
                'revision_id' => $revisionId, 'usuario_id' => $usuarioId, 'solicitada_en' => now(),
            ]);
            // La conexión de cola usa la misma base: solicitud y trabajo se confirman juntos.
            ConsultarCobrosRevision::dispatch($id)->onConnection('institucional')->onQueue('institucional');
            if ($usuarioId !== null) {
                app(Auditor::class)->registrar(Auditor::SINCRONIZAR, 'revision_pendientes', $revisionId,
                    null, ['consulta_id' => $id], Auditor::EXITOSA, 'consultar_cobros', $usuarioId);
            }

            return $id;
        });
    }

    public function caso(int $revisionId): ?object
    {
        return DB::table('revisiones_pendientes as r')->join('deudas as d', 'd.id', '=', 'r.deuda_id')
            ->join('padrones as p', 'p.id', '=', 'd.padron_id')->join('fuentes as f', 'f.id', '=', 'd.fuente_id')
            ->where('r.id', $revisionId)->first(['r.*', 'd.ausencia_detectada_en', 'd.confirmacion_pago_id',
                'd.fecha_primera_vencida', 'p.cm', 'p.numero_padron', 'f.nombre as origen', 'd.fuente_id']);
    }

    private function vigente(?object $caso): bool
    {
        return $caso && $caso->estado === 'abierta' && $caso->ausencia_detectada_en !== null && $caso->confirmacion_pago_id === null;
    }

    /** El job posee el bloqueo global de consultas; no sostiene transacciones durante HTTP. */
    public function procesar(int $id, ImportadorCobros $importador): void
    {
        $consulta = DB::table('consultas_revision')->find($id);
        if (! $consulta || ! in_array($consulta->estado, ['en_cola', 'en_curso'], true)) {
            return;
        }
        if ($consulta->estado === 'en_curso') {
            $this->fallar($id, 'El intento anterior se interrumpió.', true);

            return;
        }
        $caso = $this->caso($consulta->revision_id);
        if (! $this->vigente($caso)) {
            DB::table('consultas_revision')->where('id', $id)->update(['estado' => 'cancelada', 'finalizada_en' => now()]);

            return;
        }
        $numero = $consulta->intentos + 1;
        $intentoId = DB::transaction(function () use ($id, $numero) {
            DB::table('consultas_revision')->where('id', $id)->update(['estado' => 'en_curso', 'intentos' => $numero, 'iniciada_en' => now(), 'error' => null]);

            return DB::table('intentos_consulta_revision')->insertGetId(['consulta_id' => $id, 'numero' => $numero, 'iniciado_en' => now()]);
        });
        $hasta = CarbonImmutable::tomorrow('America/Montevideo')->toDateString();
        $desde = $caso->fecha_primera_vencida;
        if (! $desde || $desde >= $hasta || ImportadorCobros::padron($caso->numero_padron) === null || ! in_array($caso->origen, ['GeoPagos', 'SUCIVE'], true)) {
            $this->fallar($id, 'Faltan una fecha inicial, un padrón o un origen válidos para consultar.', false);

            return;
        }
        $resultados = $importador->importar($desde, $hasta, $caso->origen, 100, $consulta->usuario_id,
            progreso: function (int $importacionId) use ($intentoId) {
                DB::table('intentos_consulta_revision')->where('id', $intentoId)->update(['importacion_cobros_id' => $importacionId]);
            }, vigente: function () use ($caso) {
                if (! $this->vigente($this->caso($caso->id))) {
                    throw new \RuntimeException('El caso ya no está vigente.');
                }
            }, filtros: ['cm' => $caso->cm, 'numero_padron' => $caso->numero_padron], reintentarHttp: false);
        $resultado = $resultados[0];
        if ($resultado['estado'] === 'error') {
            $this->fallar($id, $resultado['error'], $resultado['transitorio']);

            return;
        }
        DB::transaction(function () use ($id, $intentoId, $caso, $resultado) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $estado = 'cancelada';
            if ($this->vigente($this->caso($caso->id))) {
                $filas = DB::table('observaciones_cobros')->where('importacion_id', $resultado['id']);
                $pago = (clone $filas)->whereIn('resultado', ['creadas', 'actualizadas', 'sin_cambios'])
                    ->whereRaw("datos->>'MOTIVO_ANULACION' = 'PAGO'")->exists();
                $estado = $pago ? 'pago_informado' : ($filas->exists() ? 'requiere_interpretacion' : 'sin_coincidencias');
            }
            DB::table('intentos_consulta_revision')->where('id', $intentoId)->update(['estado' => $estado, 'finalizado_en' => now()]);
            DB::table('consultas_revision')->where('id', $id)->update(['estado' => $estado, 'finalizada_en' => now()]);
        });
    }

    public function fallar(int $id, string $mensaje, bool $transitorio): void
    {
        DB::transaction(function () use ($id, $mensaje, $transitorio) {
            $consulta = DB::table('consultas_revision')->where('id', $id)->lockForUpdate()->first();
            if (! $consulta || $consulta->estado !== 'en_curso') {
                return;
            }
            DB::table('intentos_consulta_revision')->where('consulta_id', $id)->where('numero', $consulta->intentos)
                ->update(['estado' => 'fallida', 'error' => $mensaje, 'finalizado_en' => now()]);
            $vigente = $this->vigente($this->caso($consulta->revision_id));
            $reintentar = $vigente && $transitorio && $consulta->intentos < 3;
            DB::table('consultas_revision')->where('id', $id)->update([
                'estado' => ! $vigente ? 'cancelada' : ($reintentar ? 'en_cola' : 'fallida'),
                'error' => $mensaje, 'finalizada_en' => $reintentar ? null : now(),
            ]);
            if ($reintentar) {
                ConsultarCobrosRevision::dispatch($id)->onConnection('institucional')->onQueue('institucional')->delay(now()->addMinute());
            }
        });
    }
}
