<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Services\Auditoria\Auditor;
use App\Services\Sincronizacion\ConsultasRevision;
use Illuminate\Support\Facades\DB;

/** Se invoca dentro de la transacción final, bajo el mismo bloqueo que la importación. */
final class AusenciasPendientes
{
    public function evaluar(object $importacion): string
    {
        if ($importacion->parcial) {
            return 'omitida_parcial';
        }
        if (DB::table('importaciones_institucionales')->where('fuente_id', $importacion->fuente_id)
            ->where('endpoint', $importacion->endpoint)->where('id', '>', $importacion->id)->exists()) {
            return 'omitida_obsoleta';
        }
        $observaciones = DB::table('observaciones_institucionales')->where('importacion_id', $importacion->id);
        $bloqueo = (clone $observaciones)->whereNull('cm')->exists() ? 'bloqueada_identidad' : null;
        // Un CM duplicado puede estar ocupando el lugar de otro en la paginación.
        if ($bloqueo === null && (clone $observaciones)->select('cm')->groupBy('cm')->havingRaw('COUNT(*) > 1')->exists()) {
            $bloqueo = 'bloqueada_duplicados';
        }
        $base = DB::table('deudas')->where('fuente_id', $importacion->fuente_id)->whereNotNull('actualizado_institucional_en');
        $presentes = (clone $base)->whereExists(function ($q) use ($importacion) {
            $q->selectRaw('1')->from('observaciones_institucionales as o')
                ->join('padrones as p', 'p.cm', '=', 'o.cm')->whereColumn('p.id', 'deudas.padron_id')
                ->where('o.importacion_id', $importacion->id);
        });
        // Una presencia identificable es evidencia aun cuando sus demás campos se rechazaron.
        (clone $presentes)->whereNotNull('ausencia_detectada_en')->orderBy('id')->chunkById(500, function ($deudas) use ($importacion) {
            foreach ($deudas as $deuda) {
                $ultima = DB::table('revisiones_pendientes')->where('deuda_id', $deuda->id)->orderByDesc('id')->first();
                if ($ultima && $ultima->estado === 'abierta' && $ultima->motivo === 'ausencia') {
                    DB::table('revisiones_pendientes')->where('id', $ultima->id)->update([
                        'estado' => 'finalizada_reaparicion', 'reaparecida_en' => $importacion->fecha_inicio,
                        'importacion_reaparicion_id' => $importacion->id,
                    ]);
                } elseif ($ultima && $ultima->estado === 'resuelta') {
                    $this->abrir($deuda, $importacion, $ultima->id, 'reaparicion_tras_resolucion');
                    if ($deuda->confirmacion_pago_id !== null) {
                        DB::table('confirmaciones_pago')->where('id', $deuda->confirmacion_pago_id)->update([
                            'reaparecida_en' => $importacion->fecha_inicio, 'importacion_reaparicion_id' => $importacion->id,
                        ]);
                        DB::table('deudas')->where('id', $deuda->id)->update(['estado' => 'en_revision', 'confirmacion_pago_id' => null]);
                        app(Auditor::class)->registrar(Auditor::ACTUALIZAR, 'deuda', $deuda->id,
                            ['estado' => $deuda->estado, 'confirmacion_pago_id' => $deuda->confirmacion_pago_id],
                            ['estado' => 'en_revision', 'importacion_id' => $importacion->id], Auditor::EXITOSA, 'reaparicion_tras_pago');
                    }
                }
            }
        });
        $presentes->update(['ultima_presencia_en' => $importacion->fecha_inicio,
            'ultima_presencia_importacion_id' => $importacion->id, 'ausencia_detectada_en' => null, 'ausencia_importacion_id' => null]);
        if ($bloqueo !== null) {
            return $bloqueo;
        }
        // Solo deudas vistas en alguna carga completa; las cargas de prueba no crean una línea base.
        (clone $base)->whereNotNull('ultima_presencia_importacion_id')
            ->where('ultima_presencia_importacion_id', '<', $importacion->id)->whereNull('ausencia_detectada_en')
            ->orderBy('id')->chunkById(500, function ($deudas) use ($importacion) {
                foreach ($deudas as $deuda) {
                    $ultima = DB::table('revisiones_pendientes')->where('deuda_id', $deuda->id)->orderByDesc('id')->first();
                    $revisionId = $ultima?->id;
                    if (! $ultima || $ultima->estado !== 'abierta') {
                        $revisionId = $this->abrir($deuda, $importacion, $ultima?->id);
                    }
                    DB::table('deudas')->where('id', $deuda->id)->update(['ausencia_detectada_en' => $importacion->fecha_inicio, 'ausencia_importacion_id' => $importacion->id]);
                    if ($deuda->confirmacion_pago_id === null) {
                        app(ConsultasRevision::class)->solicitar($revisionId);
                    }
                }
            });

        return 'aplicada';
    }

    private function abrir(object $deuda, object $importacion, ?int $anterior, string $motivo = 'ausencia'): int
    {
        return DB::table('revisiones_pendientes')->insertGetId([
            'deuda_id' => $deuda->id, 'anterior_id' => $anterior, 'importacion_apertura_id' => $importacion->id,
            'detectada_en' => $importacion->fecha_inicio, 'ultima_presencia_en' => $deuda->ultima_presencia_en,
            'importe_institucional' => $deuda->importe_vencido, 'motivo' => $motivo, 'estado' => 'abierta',
            'reaparecida_en' => $motivo === 'reaparicion_tras_resolucion' ? $importacion->fecha_inicio : null,
            'importacion_reaparicion_id' => $motivo === 'reaparicion_tras_resolucion' ? $importacion->id : null,
        ]);
    }
}
