<?php

namespace App\Services\Seguimiento;

use App\Models\CorteMuestra;
use App\Models\Muestra;
use App\Models\Padron;
use App\Services\Auditoria\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GenerarMuestra
{
    public function __construct(
        private readonly GenerarCorte $cortes,
        private readonly Auditor $auditor
    ) {}

    public function generar(int $muestraId): void
    {
        DB::transaction(function () use ($muestraId) {

            $this->cortes->bloquearCaptura();

            $muestra = Muestra::query()
                ->lockForUpdate()
                ->findOrFail($muestraId);

            // Evita generar nuevamente una muestra completada.
            if ($muestra->generacionCompletada()) {
                return;
            }

            if (
                $muestra->estado_generacion
                !== Muestra::GENERACION_PROCESANDO
            ) {
                return;
            }

            if ($muestra->estado !== 'activa') {
                throw ValidationException::withMessages([
                    'muestra' => 'La muestra no está activa.',
                ]);
            }

            // Protección adicional contra duplicaciones.
            if (
                $muestra->padrones()->exists()
                || $muestra->cortes()->exists()
            ) {
                throw new \LogicException(
                    'La muestra ya contiene integrantes o cortes.'
                );
            }

            $tipo = $muestra->criterio['tipo'];

            if ($tipo === 'cartera') {

                $consulta = $this->cortes
                    ->carteraPendiente()
                    ->selectRaw(
    'CAST(? AS BIGINT) AS muestra_id, p.id AS padron_id',
    [$muestra->id]
)
                    ->distinct();

                DB::table('muestra_padron')->insertUsing(
                    ['muestra_id', 'padron_id'],
                    $consulta
                );

            } elseif ($tipo === 'individual') {

                $ids = $muestra->criterio['padron_ids'] ?? [];

                $padrones = Padron::whereIn('id', $ids)
                    ->pluck('id');

                if ($padrones->count() !== count($ids)) {
                    throw ValidationException::withMessages([
                        'padron_ids' =>
                            'Alguno de los padrones seleccionados ya no existe.',
                    ]);
                }

                foreach ($padrones->chunk(1000) as $bloque) {
                    DB::table('muestra_padron')->insert(
                        $bloque->map(fn ($id) => [
                            'muestra_id' => $muestra->id,
                            'padron_id' => $id,
                        ])->values()->all()
                    );
                }

            } else {
                throw new \LogicException(
                    'Tipo de muestra no admitido.'
                );
            }

            $cantidad = DB::table('muestra_padron')
                ->where('muestra_id', $muestra->id)
                ->count();

            if ($cantidad === 0) {
                throw ValidationException::withMessages([
                    'cartera' =>
                        'No hay padrones para integrar la muestra.',
                ]);
            }

            $corte = $this->cortes->generar(
                $muestra,
                CorteMuestra::MANUAL,
                $muestra->creada_por
            );

            $muestra->update([
                'estado_generacion' =>
                    Muestra::GENERACION_COMPLETADA,

                'capturada_en' => $corte->generado_en,

                'generacion_finalizada_en' => now(),

                'error_generacion' => null,
            ]);

            $this->auditor->registrar(
                Auditor::EJECUTAR,
                'muestras',
                $muestra->id,
                despues: [
                    'tipo' => $tipo,
                    'padrones' => $cantidad,
                    'corte_inicial_id' => $corte->id,
                    'estado_generacion' =>
                        Muestra::GENERACION_COMPLETADA,
                ],
                accion: 'GENERAR_MUESTRA',
                userId: $muestra->creada_por
            );
        });
    }
}