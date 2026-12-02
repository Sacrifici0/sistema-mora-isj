<?php

namespace App\Services\Reportes;

use App\Models\CorteMuestra;
use App\Models\Fuente;
use App\Models\Muestra;
use Carbon\CarbonImmutable;
use DateTimeInterface;

class ResumenCobrosPeriodo
{
    public function __construct(private readonly GeneradorExcel $excel) {}

    public function generar(string $ruta, Muestra $muestra, CorteMuestra $desde, CorteMuestra $hasta, array $datos): void
    {
        $writer = $this->excel->crear($ruta);
        try {
            $hoja = $writer->getCurrentSheet();
            $hoja->setName('Resumen');
            $hoja->setColumnWidth(48, 1);
            $this->excel->encabezado($writer, ['Resumen de cobros del período']);
            $this->excel->fila($writer, ['Muestra', $muestra->nombre]);
            foreach (['Antes' => $desde, 'Después' => $hasta] as $etiqueta => $corte) {
                $this->excel->fila($writer, ["Corte $etiqueta (hora de Uruguay)", $this->fechaHora($corte->generado_en)]);
            }
            $this->excel->encabezado($writer, ['Indicador', 'Con gestión', 'Sin gestión', 'Total']);
            $indicadores = $datos['indicadores'];
            $grupos = [$indicadores['gestionados'], $indicadores['no_gestionados'], $indicadores['totales']];
            foreach ([
                'padrones' => 'Padrones de la muestra',
                'padrones_evaluables' => 'Evaluables',
                'padrones_no_evaluables' => 'No evaluables',
                'pago_informado' => 'Con pago informado',
                'otra_anulacion' => 'Otra anulación',
                'indeterminado' => 'Indeterminado',
                'sin_cobros_informados' => 'Sin cobros informados',
                'sin_informacion_confiable' => 'Sin información confiable',
            ] as $clave => $etiqueta) {
                $this->excel->fila($writer, [$etiqueta, ...array_column($grupos, $clave)]);
            }
            $tasas = array_map(fn ($g) => $g['padrones_evaluables'] ? $g['pago_informado'] / $g['padrones_evaluables'] : 'Sin dato', $grupos);
            $this->excel->fila($writer, ['Pago informado sobre evaluables', ...$tasas], array_fill(1, 3, $this->excel->estiloPorcentaje()));

            $hoja = $writer->addNewSheetAndMakeItCurrent();
            $hoja->setName('Gestión y pago');
            $hoja->setColumnWidth(59, 1);
            $this->excel->encabezado($writer, ['Orden respecto de la primera gestión del período', 'Padrones']);
            foreach (['pagos_anteriores' => 'Pago anterior', 'pagos_posteriores' => 'Pago posterior', 'orden_indeterminado' => 'Orden indeterminado'] as $clave => $etiqueta) {
                $this->excel->fila($writer, [$etiqueta, $indicadores['gestionados'][$clave]]);
            }
            $this->excel->fila($writer, ['Un pago posterior no implica que la gestión lo haya causado.']);

            $hoja = $writer->addNewSheetAndMakeItCurrent();
            $hoja->setName('Cobertura por fuente');
            $hoja->setColumnWidth(33, 2, 3, 4);
            $this->excel->encabezado($writer, ['Fuente', 'Inicio institucional', 'Fin institucional', 'Cobertura', 'Registros recibidos', 'Registros de la muestra', 'Registros inválidos', 'Identidades repetidas']);
            $importaciones = $datos['importaciones']->keyBy('fuente');
            foreach (Fuente::INSTITUCIONALES as $fuente) {
                $periodo = $datos['periodos_institucionales'][$fuente] ?? [];
                $importacion = $importaciones->get($fuente);
                $cobertura = 'Sin período evaluable';
                if (($periodo['estado'] ?? null) === 'disponible') {
                    $cobertura = $importacion && $importacion['estado'] === 'ok' && ! $importacion['provisional']
                        ? 'Completa' : 'Con incidencias o incompleta';
                }
                $resumen = $importacion['resumen'] ?? [];
                $this->excel->fila($writer, [$fuente, $this->fechaHora($periodo['inicio'] ?? null), $this->fechaHora($periodo['fin'] ?? null), $cobertura,
                    $resumen['recibidos'] ?? null, $resumen['pertenecientes_muestra'] ?? null,
                    $resumen['invalidos'] ?? null, $resumen['identidades_repetidas'] ?? null]);
            }
        } finally {
            $writer->close();
        }
    }

    private function fechaHora(DateTimeInterface|string|null $fecha): ?string
    {
        return $fecha === null ? null : CarbonImmutable::parse($fecha)->tz('America/Montevideo')->format('d/m/Y H:i');
    }
}
