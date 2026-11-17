<?php

namespace App\Services\Seguimiento;

use App\Models\CorteMuestra;
use App\Models\Deuda;
use App\Models\Muestra;
use App\Services\Auditoria\Auditor;
use App\Services\Cartera\MoraActual;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Congela la situación de cada padrón de una muestra. La ausencia en pendientes
 * no da de baja la deuda: su importe queda fijo, así que hay que distinguirla
 * sin afirmar que el padrón se regularizó.
 */
class GenerarCorte
{
    private const ENDPOINTS_PENDIENTES = ['facturas/pendientes', 'sucive/facturas/pendientes'];

    private const BLOQUE = 1000;

    public function __construct(private readonly MoraActual $mora, private readonly Auditor $auditor) {}

    public function sincronizacionEnCurso(): bool
    {
        return DB::table('ejecuciones_sincronizacion')->where('estado', 'en_curso')->exists();
    }

    // ponytail: síncrono; si el corte manual tarda demasiado con muestras grandes, pasarlo a un job.
    public function generar(Muestra $muestra, string $tipo, ?int $usuarioId = null): CorteMuestra
    {
        return DB::transaction(function () use ($muestra, $tipo, $usuarioId) {
            // Comparte el cierre de ausencias y las decisiones de pago.
            DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
            $importaciones = $this->ultimasImportacionesCompletas();
            $corte = CorteMuestra::create([
                'muestra_id' => $muestra->id,
                'fecha_corte' => now('America/Montevideo')->toDateString(),
                'tipo' => $tipo,
                'usuario_id' => $usuarioId,
                'generado_en' => now(),
                'importaciones' => $importaciones->values()->all(),
                'sincronizacion_en_curso' => $this->sincronizacionEnCurso(),
            ]);

            $padrones = 0;
            DB::table('muestra_padron as mp')
                ->join('padrones as p', 'p.id', '=', 'mp.padron_id')
                ->where('mp.muestra_id', $muestra->id)
                ->select('p.id', 'p.cm', 'p.fuente_id')
                ->orderBy('p.id')
                ->chunk(self::BLOQUE, function (Collection $bloque) use ($corte, $importaciones, &$padrones) {
                    DB::table('corte_padrones')->insert($this->filas($corte->id, $bloque, $importaciones));
                    $padrones += $bloque->count();
                });

            $this->auditor->registrar(
                Auditor::EJECUTAR, 'cortes_muestra', $corte->id,
                despues: ['muestra_id' => $muestra->id, 'tipo' => $tipo, 'padrones' => $padrones],
                accion: 'GENERAR_CORTE', userId: $usuarioId
            );

            return $corte;
        });
    }

    /** Nivel común a todas las clasificaciones; si discrepan no hay un segmento único. */
    public static function nivelUnico(array $evaluaciones): ?int
    {
        $niveles = array_column($evaluaciones, 'nivel');

        return count(array_unique($niveles, SORT_REGULAR)) === 1 ? $niveles[0] : null;
    }

    /** Las importaciones parciales o fallidas no sirven para afirmar una ausencia. */
    private function ultimasImportacionesCompletas(): Collection
    {
        return DB::table('importaciones_institucionales')
            ->whereIn('endpoint', self::ENDPOINTS_PENDIENTES)
            ->where('parcial', false)
            ->whereIn('estado', ['ok', 'con_incidencias'])
            ->orderBy('fuente_id')->orderByDesc('fecha_inicio')->orderByDesc('id')
            ->selectRaw('DISTINCT ON (fuente_id) id, fuente_id, fecha_inicio')
            ->get()
            ->keyBy('fuente_id')
            ->map(fn ($i) => ['id' => $i->id, 'fuente_id' => $i->fuente_id, 'fecha_inicio' => Carbon::parse($i->fecha_inicio)->toIso8601String()]);
    }

    private function filas(int $corteId, Collection $padrones, Collection $importaciones): array
    {
        $deudas = $this->mora->proyectar(Deuda::query())
            ->withExists(['revisionesPendientes as revision_abierta' => fn ($q) => $q->where('estado', 'abierta')])
            ->whereIn('deudas.padron_id', $padrones->pluck('id'))
            ->get()
            ->groupBy('padron_id');
        $confirmaciones = DB::table('confirmaciones_pago as c')->join('users as u', 'u.id', '=', 'c.usuario_id')
            ->whereIn('c.id', $deudas->flatten(1)->pluck('confirmacion_pago_id')->filter())
            ->get(['c.id', 'c.usuario_id', 'u.name as usuario_nombre', 'c.confirmada_en', 'c.observacion_cobro_id', 'c.observaciones'])
            ->keyBy('id');
        $observados = $this->observados($padrones, $importaciones);

        return $padrones->map(function ($padron) use ($corteId, $deudas, $importaciones, $observados, $confirmaciones) {
            // deudas_padron_fuente_unique: como máximo una deuda por padrón y fuente.
            $deuda = $deudas->get($padron->id)?->firstWhere('fuente_id', $padron->fuente_id);
            $evaluaciones = $deuda?->evaluaciones_mora ?? [];

            return [
                'corte_id' => $corteId,
                'padron_id' => $padron->id,
                'deuda_id' => $deuda?->id,
                'estado_deuda' => $deuda?->estado,
                'revision_abierta' => (bool) $deuda?->revision_abierta,
                'confirmacion_pago' => $deuda?->estado === 'pagada' && $confirmaciones->has($deuda->confirmacion_pago_id)
                    ? json_encode($confirmaciones[$deuda->confirmacion_pago_id], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
                'estado_observacion' => match (true) {
                    ! $importaciones->has($padron->fuente_id) => 'sin_referencia',
                    isset($observados[$padron->fuente_id][$padron->cm]) => 'observada',
                    default => 'no_observada',
                },
                'importe_vencido' => $deuda?->importe_vencido,
                'dias_mora' => $deuda?->dias_mora,
                'nivel_segmento' => self::nivelUnico($evaluaciones),
                'evaluaciones' => json_encode($evaluaciones, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'fecha_primera_vencida' => $deuda?->fecha_primera_vencida?->format('Y-m-d'),
            ];
        })->all();
    }

    /**
     * Se busca en las observaciones y no en actualizado_institucional_en: una fila
     * con incidencias se observó aunque no haya actualizado la deuda.
     */
    private function observados(Collection $padrones, Collection $importaciones): array
    {
        $observados = [];
        foreach ($padrones->whereNotNull('fuente_id')->groupBy('fuente_id') as $fuenteId => $grupo) {
            if (! $importaciones->has($fuenteId)) {
                continue;
            }
            $observados[$fuenteId] = DB::table('observaciones_institucionales')
                ->where('importacion_id', $importaciones[$fuenteId]['id'])
                ->whereIn('cm', $grupo->pluck('cm'))
                ->distinct()->pluck('cm')->flip()->all();
        }

        return $observados;
    }
}
