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
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;
use App\Services\Sincronizacion\EjecucionesSincronizacion;
use App\Models\Fuente;
use Carbon\CarbonInterface;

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
    return DB::table('ejecuciones_sincronizacion')
        ->whereIn('estado', EjecucionesSincronizacion::ACTIVOS)
        ->exists()
        || DB::table('importaciones_institucionales')
            ->where('estado', 'en_curso')
            ->exists();
}
public function exigirSinSincronizacion(): void
{
    if ($this->sincronizacionEnCurso()) {
        throw ValidationException::withMessages([
            'sincronizacion' =>
                'Hay una sincronización institucional activa. '
                .'Esperá a que finalice antes de generar la muestra o el corte.',
        ]);
    }
}

public function generar(
    Muestra $muestra,
    string $tipo,
    ?int $usuarioId = null,
    ?string $fechaProgramada = null
): CorteMuestra
    {
return DB::transaction(function () use (
    $muestra,
    $tipo,
    $usuarioId,
    $fechaProgramada
) {
                // Comparte el cierre de ausencias y las decisiones de pago.
            $this->bloquearCaptura();
            $fechaReferencia = now('America/Montevideo');
            $importaciones = $this->ultimasImportacionesCompletas();
            $corte = CorteMuestra::create([
    'muestra_id' => $muestra->id,

    'fecha_corte' => $fechaReferencia->toDateString(),

    'fecha_programada' => $tipo === CorteMuestra::AUTOMATICO
        ? ($fechaProgramada ?? $fechaReferencia->toDateString())
        : null,

    'tipo' => $tipo,

    'usuario_id' => $usuarioId,

    'generado_en' => $fechaReferencia->copy()->utc(),

    'importaciones' => $importaciones->values()->all(),

    'sincronizacion_en_curso' => $this->sincronizacionEnCurso(),
]);

            $padrones = 0;
            DB::table('muestra_padron as mp')
                ->join('padrones as p', 'p.id', '=', 'mp.padron_id')
                ->where('mp.muestra_id', $muestra->id)
                ->select('p.id', 'p.cm', 'p.fuente_id')
                ->orderBy('p.id')
                ->chunk(
                    self::BLOQUE,
                    function (Collection $bloque) use (
                        $corte,
                        $importaciones,
                        $fechaReferencia,
                        &$padrones
                    ) {
                        DB::table('corte_padrones')->insert(
                            $this->filas(
                                $corte->id,
                                $bloque,
                                $importaciones,
                                $fechaReferencia
                            )
                        );

                        $padrones += $bloque->count();
                    }
                );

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
    public function ultimasImportacionesCompletas(): Collection
{
    return DB::table('importaciones_institucionales')
        ->whereIn('endpoint', self::ENDPOINTS_PENDIENTES)
        ->orderBy('fuente_id')
        ->orderByDesc('fecha_inicio')
        ->orderByDesc('id')
        ->selectRaw(
            'DISTINCT ON (fuente_id)
            id,
            fuente_id,
            fecha_inicio,
            fecha_fin,
            estado,
            parcial'
        )
        ->get()
        ->filter(fn ($i) =>
            ! $i->parcial
            && $i->fecha_fin !== null
            && in_array(
                $i->estado,
                ['ok', 'con_incidencias'],
                true
            )
        )
        ->keyBy('fuente_id')
        ->map(fn ($i) => [
            'id' => $i->id,
            'fuente_id' => $i->fuente_id,
            'fecha_inicio' => Carbon::parse(
                $i->fecha_inicio
            )->toIso8601String(),
            'fecha_fin' => Carbon::parse(
                $i->fecha_fin
            )->toIso8601String(),
        ]);
}

    public function carteraPendiente(): Builder
    {
        $importaciones = $this->ultimasImportacionesCompletas();

        $fuentes = Fuente::query()
            ->whereIn('nombre', Fuente::INSTITUCIONALES)
            ->pluck('id');

        if (
            $fuentes->count() !== count(Fuente::INSTITUCIONALES)||
            $fuentes->contains(
                fn ($id) => ! $importaciones->has($id)
            )
        ) {
            throw ValidationException::withMessages([
    'cartera' =>
        'La última importación de cada fuente institucional '
        .'debe estar completa y finalizada correctamente '
        .'para generar una muestra de toda la cartera.',
]);
        }

        return DB::table('deudas as d')
            ->join('padrones as p', 'p.id', '=', 'd.padron_id')
            ->whereColumn('d.fuente_id', 'p.fuente_id')
            ->where('d.estado', 'pendiente')
            ->whereIn('p.fuente_id', $fuentes)
            ->whereExists(function ($consulta) use ($importaciones) {
                $consulta->selectRaw('1')
                    ->from('observaciones_institucionales as o')
                    ->whereColumn('o.cm', 'p.cm')
                    ->where(function ($referencias) use ($importaciones) {
                        foreach ($importaciones as $importacion) {
                            $referencias->orWhere(function ($referencia) use ($importacion) {
                                $referencia
                                    ->where('p.fuente_id', $importacion['fuente_id'])
                                    ->where('o.importacion_id', $importacion['id']);
                            });
                        }
                    });
            });
    }

    public function bloquearCaptura(): void
{
    if (DB::transactionLevel() === 0) {
        throw new \LogicException(
            'La captura debe realizarse dentro de una transacción.'
        );
    }

    // Impide que se registre una nueva ejecución institucional.
    DB::select('SELECT pg_advisory_xact_lock(271026, 3)');

    // Coordina las escrituras institucionales.
    DB::select('SELECT pg_advisory_xact_lock(271026, 2)');

    $this->exigirSinSincronizacion();
}

    private function filas(
        int $corteId,
        Collection $padrones,
        Collection $importaciones,
        CarbonInterface $fechaReferencia
    ): array
    {
        $deudas = $this->mora
            ->proyectar(Deuda::query(), $fechaReferencia)
            ->withExists([
                'revisionesPendientes as revision_abierta' =>
                    fn ($q) => $q->where('estado', 'abierta')
            ])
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
