<?php

namespace App\Services\Reportes;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

class GeneradorExcel
{
    public const MAX_FILAS_HOJA = 1048576;

    public function crear(string $ruta): Writer
    {
        $directorio = dirname($ruta);

        if (! is_dir($directorio)
            && ! mkdir($directorio, 0700, true)
            && ! is_dir($directorio)) {
            throw new RuntimeException(
                'No se pudo crear el directorio del reporte.'
            );
        }

        $opciones = new Options(
            SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY: false,
            DEFAULT_COLUMN_WIDTH: 24.0,
            tempFolder: $directorio,
            SHOULD_USE_INLINE_STRINGS: true,
        );

        $writer = new Writer($opciones);

        $writer->openToFile($ruta);

        return $writer;
    }

    public function encabezado(
        Writer $writer,
        array $columnas
    ): void {
        $estilo = new Style(
            fontBold: true,
            fontSize: 11,
            fontColor: 'FFFFFF',
            backgroundColor: '215E43',
            shouldWrapText: true,
        );

        $celdas = array_map(
            fn ($valor) => new StringCell(
                (string) $valor,
                $estilo
            ),
            $columnas
        );

        $writer->addRow(
            new Row(array_values($celdas), height: 28)
        );
    }

    public function fila(
        Writer $writer,
        array $valores,
        array $estilos = []
    ): void {
        $celdas = [];

        foreach (array_values($valores) as $indice => $valor) {
            $estilo = $estilos[$indice] ?? null;

            $celdas[] = is_string($valor)
                ? new StringCell($valor, $estilo)
                : Cell::fromValue($valor, $estilo);
        }

        $writer->addRow(new Row($celdas));
    }

    public function estiloMoneda(): Style
    {
        return new Style(
            format: '"$" #,##0.00'
        );
    }

    public function estiloEntero(): Style
    {
        return new Style(
            format: '0'
        );
    }

    public function estiloPorcentaje(): Style
    {
        return new Style(
            format: '0.00%'
        );
    }

    public function estiloTexto(): Style
    {
        return new Style(
            format: '@'
        );
    }
}