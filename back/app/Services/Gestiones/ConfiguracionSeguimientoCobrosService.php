<?php

declare(strict_types=1);

namespace App\Services\Gestiones;

use App\Models\ConfiguracionSeguimientoCobros;
use App\Services\Auditoria\Auditor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ConfiguracionSeguimientoCobrosService
{
    public function __construct(
        private readonly Auditor $auditor
    ) {}

    public function obtener(): ConfiguracionSeguimientoCobros
    {
        $configuracion = ConfiguracionSeguimientoCobros::find(1);

        abort_unless(
            $configuracion,
            409,
            'Falta la configuración de seguimiento de cobros.'
        );

        return $configuracion;
    }

    public function actualizar(
        array $datos
    ): ConfiguracionSeguimientoCobros {
        return DB::transaction(function () use ($datos) {

            $configuracion = ConfiguracionSeguimientoCobros::query()
                ->whereKey(1)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $configuracion,
                409,
                'Falta la configuración de seguimiento de cobros.'
            );

            // Control de concurrencia.
            abort_if(
                (int) $configuracion->version !== (int) $datos['version'],
                409,
                'La configuración cambió desde que la abriste. Actualizá los datos antes de guardar.'
            );

            // Guardar los valores anteriores.
            $antes = $configuracion->only([
                'cantidad',
                'unidad',
                'version',
            ]);

            $configuracion->fill([
                'cantidad' => (int) $datos['cantidad'],
                'unidad' => $datos['unidad'],
            ]);

            // Solo guardar y auditar si existen cambios.
            if ($configuracion->isDirty()) {

                $configuracion->version++;
                $configuracion->save();

                $this->auditor->registrar(
                    Auditor::ACTUALIZAR,
                    'configuracion_seguimiento_cobros',
                    $configuracion->id,
                    $antes,
                    $configuracion->only([
                        'cantidad',
                        'unidad',
                        'version',
                    ]),
                    accion: 'CONFIGURAR_SEGUIMIENTO_COBROS',
                );
            }

            return $configuracion;
        });
    }

    public function calcularFechaLimite(
        CarbonImmutable $fechaGestion,
        ConfiguracionSeguimientoCobros $configuracion
    ): CarbonImmutable {
        return match ($configuracion->unidad) {

            'dias' => $fechaGestion->addDays(
                $configuracion->cantidad
            ),

            'semanas' => $fechaGestion->addWeeks(
                $configuracion->cantidad
            ),

            'meses' => $fechaGestion->addMonthsNoOverflow(
                $configuracion->cantidad
            ),
        };
    }
}