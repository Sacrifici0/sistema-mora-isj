<?php

namespace App\Services\Reportes;

use App\Services\Cartera\CarteraService;
use Illuminate\Support\Facades\DB;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use RuntimeException;
use Throwable;

class ReporteCartera
{
    public function __construct(
        private readonly CarteraService $cartera,
        private readonly GeneradorExcel $excel,
    ) {}

    public function generar(
        array $filtros,
        string $ruta
    ): int {
        $writer = $this->excel->crear($ruta);

        $cantidad = 0;
        $cerrado = false;

        try {
            $hoja = $writer->getCurrentSheet();

            $hoja->setName('Cartera');

            // Configuración del ancho de las columnas.
            $hoja->setColumnWidth(14.0, 1);
            $hoja->setColumnWidth(16.0, 2);
            $hoja->setColumnWidth(45.0, 3);
            $hoja->setColumnWidth(23.0, 4);
            $hoja->setColumnWidth(17.0, 5);
            $hoja->setColumnWidth(20.0, 6);

            // Mantener visible la primera fila.
            $hoja->setSheetView(
                new SheetView(freezeRow: 2)
            );

            // Encabezados del reporte.
            $this->excel->encabezado($writer, [
                'CM',
                'Padrón',
                'Tributo',
                'Deuda vencida',
                'Días de mora',
                'Tiene convenio',
            ]);

            // Formato de las columnas.
            $estilos = [
                0 => $this->excel->estiloTexto(),
                1 => $this->excel->estiloTexto(),
                3 => $this->excel->estiloMoneda(),
                4 => $this->excel->estiloEntero(),
            ];

            DB::transaction(function () use (
                $filtros,
                $writer,
                $estilos,
                &$cantidad
            ) {
                // Mantener una lectura consistente durante
                // toda la generación del reporte.
                DB::statement(
                    'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY'
                );

                $consulta = $this->cartera
                    ->consultaExportacion($filtros);

                $bloque = (int) config(
                    'reportes.tamano_bloque',
                    1000
                );

                // Procesar los registros por bloques.
                foreach ($consulta->lazyById(
                    $bloque,
                    'deudas.id',
                    'id'
                ) as $deuda) {
                    if ($cantidad >= GeneradorExcel::MAX_FILAS_HOJA - 1) {
                        throw new RuntimeException(
                            'La cartera supera el límite de filas de una hoja Excel.'
                        );
                    }

                    $convenio = match (
                        strtoupper(trim(
                            (string) $deuda->convenio_informado
                        ))
                    ) {
                        'SI' => 'Sí',
                        'NO' => 'No',
                        default => 'Sin informar',
                    };

                    $this->excel->fila($writer, [
                        $deuda->cm === null
                            ? null
                            : (string) $deuda->cm,

                        $deuda->numero_padron === null
                            ? null
                            : (string) $deuda->numero_padron,

                        $deuda->tributo_nombre,

                        $deuda->importe_vencido === null
                            ? null
                            : (float) $deuda->importe_vencido,

                        $deuda->dias_mora === null
                            ? null
                            : (int) $deuda->dias_mora,

                        $convenio,
                    ], $estilos);

                    $cantidad++;
                }
            });

            // Aplicar autofiltros desde la columna A hasta la F,
            // incluyendo todos los registros exportados.
            $hoja->setAutoFilter(
                new AutoFilter(
                    fromColumnIndex: 0,
                    fromRow: 1,
                    toColumnIndex: 5,
                    toRow: $cantidad + 1,
                )
            );

            // Finalizar la escritura del archivo.
            $writer->close();
            $cerrado = true;

            return $cantidad;

        } catch (Throwable $e) {
            if (! $cerrado) {
                try {
                    $writer->close();
                } catch (Throwable) {
                    // Se conserva la excepción original.
                }
            }

            // Eliminar el archivo si la generación falla.
            if (is_file($ruta)) {
                unlink($ruta);
            }

            throw $e;
        }
    }
}