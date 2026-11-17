<?php

declare(strict_types=1);

namespace App\Services\Cartera;

use App\Integrations\Institucional\CobroInstitucional;
use App\Integrations\Institucional\ImportadorCobros;
use App\Models\Deuda;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResolverDeuda
{
    public function confirmar(int $revisionId, int $observacionId, string $observaciones, User $usuario): int
    {
        return DB::transaction(function () use ($revisionId, $observacionId, $observaciones, $usuario) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $revision = DB::table('revisiones_pendientes')->find($revisionId);
            abort_unless($revision, 404);
            $deuda = Deuda::lockForUpdate()->findOrFail($revision->deuda_id);
            if ($revision->estado !== 'abierta' || $deuda->ausencia_detectada_en === null || $deuda->confirmacion_pago_id !== null) {
                throw ValidationException::withMessages(['revision' => 'La deuda debe seguir ausente y tener una revisión abierta sin pago confirmado.']);
            }
            if (DB::table('importaciones_institucionales')->where('fuente_id', $deuda->fuente_id)->where('estado', 'en_curso')->exists()) {
                throw ValidationException::withMessages(['revision' => 'Esperá a que termine la sincronización de este origen antes de confirmar.']);
            }
            // También protege ante una presencia posterior recibida en una carga incompleta.
            if (DB::table('observaciones_institucionales as o')->join('importaciones_institucionales as i', 'i.id', '=', 'o.importacion_id')
                ->where('i.fuente_id', $deuda->fuente_id)->where('o.cm', $deuda->padron->cm)
                ->where('i.id', '>', $deuda->ausencia_importacion_id ?? $revision->importacion_apertura_id)->exists()) {
                throw ValidationException::withMessages(['revision' => 'Existe una presencia posterior del padrón. Revisá su situación antes de confirmar.']);
            }
            $consulta = DB::table('consultas_revision')->where('revision_id', $revisionId)->orderByDesc('id')->first();
            $evidencia = $consulta && $consulta->estado === 'pago_informado'
                ? DB::table('observaciones_cobros as o')
                    ->join('intentos_consulta_revision as t', 't.importacion_cobros_id', '=', 'o.importacion_id')
                    ->join('importaciones_cobros as i', 'i.id', '=', 'o.importacion_id')
                    ->where('t.consulta_id', $consulta->id)->where('t.estado', 'pago_informado')
                    ->where('o.id', $observacionId)->where('i.fuente_id', $deuda->fuente_id)
                    ->whereIn('i.estado', ['ok', 'con_incidencias'])
                    ->whereRaw("i.resumen->'avisos' IS NULL")
                    ->whereIn('o.resultado', ['creadas', 'actualizadas', 'sin_cambios'])
                    ->select('o.datos', 'i.fecha_desde', 'i.fecha_hasta')->first() : null;
            $datos = $evidencia ? json_decode($evidencia->datos, true) : null;
            if (! $datos || ($datos['MOTIVO_ANULACION'] ?? null) !== 'PAGO'
                || CobroInstitucional::identificador($datos['CM'] ?? null) !== $deuda->padron->cm
                || ImportadorCobros::padron($datos['NUMERO_PADRON'] ?? null) !== ImportadorCobros::padron($deuda->padron->numero_padron)) {
                throw ValidationException::withMessages(['observacion_cobro_id' => 'Se requiere un cobro coincidente con motivo PAGO de la última consulta completa del caso.']);
            }
            $id = DB::table('confirmaciones_pago')->insertGetId([
                'deuda_id' => $deuda->id, 'revision_id' => $revisionId, 'observacion_cobro_id' => $observacionId,
                'usuario_id' => $usuario->id, 'confirmada_en' => now(), 'observaciones' => $observaciones, 'estado_anterior' => $deuda->estado,
            ]);
            $antes = ['estado' => $deuda->estado, 'confirmacion_pago_id' => null];
            $deuda->update(['estado' => 'pagada', 'confirmacion_pago_id' => $id]);
            DB::table('revisiones_pendientes')->where('id', $revisionId)->update(['estado' => 'resuelta']);
            app(Auditor::class)->registrar(Auditor::VALIDAR, 'deuda', $deuda->id, $antes,
                ['estado' => 'pagada', 'confirmacion_pago_id' => $id, 'observacion_cobro_id' => $observacionId, 'observaciones' => $observaciones],
                Auditor::EXITOSA, 'confirmar_pago', $usuario->id);

            return $id;
        });
    }

    public function revertir(int $confirmacionId, string $motivo, User $usuario): void
    {
        DB::transaction(function () use ($confirmacionId, $motivo, $usuario) {
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $confirmacion = DB::table('confirmaciones_pago')->find($confirmacionId);
            abort_unless($confirmacion, 404);
            $deuda = Deuda::lockForUpdate()->findOrFail($confirmacion->deuda_id);
            if ($deuda->confirmacion_pago_id !== $confirmacionId || $confirmacion->revertida_en || $confirmacion->reaparecida_en) {
                throw ValidationException::withMessages(['confirmacion' => 'Esta confirmación ya no está vigente. Actualizá la ficha.']);
            }
            DB::table('confirmaciones_pago')->where('id', $confirmacionId)->update([
                'revertida_en' => now(), 'revertida_por' => $usuario->id, 'motivo_reversion' => $motivo,
            ]);
            $deuda->update(['estado' => $confirmacion->estado_anterior, 'confirmacion_pago_id' => null]);
            DB::table('revisiones_pendientes')->where('id', $confirmacion->revision_id)->update(['estado' => 'abierta']);
            app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'deuda', $deuda->id,
                ['estado' => 'pagada', 'confirmacion_pago_id' => $confirmacionId],
                ['estado' => $deuda->estado, 'confirmacion_pago_id' => null, 'motivo' => $motivo], Auditor::EXITOSA, 'revertir_pago', $usuario->id);
        });
    }
}
