<?php

namespace App\Console\Commands;

use App\Models\Reporte;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class LimpiarReportes extends Command
{
    protected $signature = 'reportes:limpiar';

    protected $description =
        'Elimina los archivos de reportes vencidos.';

    public function handle(): int
    {
        $disco = Storage::disk(
            config('reportes.disco')
        );

        $cantidad = 0;
        $errores = 0;

        Reporte::query()
            ->where('estado', Reporte::COMPLETADO)
            ->whereNotNull('expira_en')
            ->where('expira_en', '<=', now())
            ->chunkById(100, function ($reportes) use (
                $disco,
                &$cantidad,
                &$errores
            ) {
                foreach ($reportes as $reporte) {
                    try {
                        if (
                            $reporte->ruta_archivo !== null
                            && $disco->exists(
                                $reporte->ruta_archivo
                            )
                        ) {
                            $disco->delete(
                                $reporte->ruta_archivo
                            );
                        }

                        $reporte->update([
                            'estado' => Reporte::EXPIRADO,
                            'ruta_archivo' => null,
                        ]);

                        $cantidad++;
                    } catch (Throwable $e) {
                        report($e);

                        $errores++;
                    }
                }
            });

        $this->info(
            "Reportes expirados: {$cantidad}."
        );

        if ($errores > 0) {
            $this->error(
                "Errores de limpieza: {$errores}."
            );

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}