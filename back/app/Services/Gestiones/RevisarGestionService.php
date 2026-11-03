<?php

namespace App\Services\Gestiones;

use App\Models\Accion;
use App\Models\RevisionAccion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevisarGestionService
{
    public function validar(Accion $accion, int $usuarioId): Accion
    {
        return $this->revisar(
            $accion,
            $usuarioId,
            'VALIDADA',
            null
        );
    }

    public function observar(
        Accion $accion,
        int $usuarioId,
        string $observacion
    ): Accion {
        return $this->revisar(
            $accion,
            $usuarioId,
            'OBSERVADA',
            $observacion
        );
    }

    private function revisar(
        Accion $accion,
        int $usuarioId,
        string $resultado,
        ?string $observacion
    ): Accion {
        return DB::transaction(function () use (
            $accion,
            $usuarioId,
            $resultado,
            $observacion
        ) {
            $gestion = Accion::query()
                ->lockForUpdate()
                ->findOrFail($accion->id);

            if ($gestion->estado !== 'REGISTRADA') {
                throw ValidationException::withMessages([
                    'estado' => 'Solo se pueden revisar gestiones registradas.',
                ]);
            }

            RevisionAccion::create([
                'accion_id' => $gestion->id,
                'user_id' => $usuarioId,
                'fecha_hora' => now(),
                'resultado' => $resultado,
                'observacion' => $observacion,
            ]);

            $gestion->update([
                'estado' => $resultado,
            ]);

            return $gestion->refresh();
        });
    }
}
