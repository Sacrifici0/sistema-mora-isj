<?php

namespace App\Services\Gestiones;

use App\Models\Accion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActualizarGestionService
{
    public function actualizar(Accion $accion, array $datos): Accion
    {
        return DB::transaction(function () use ($accion, $datos) {

            // Bloquear la gestión durante la actualización.
            $gestion = Accion::query()
                ->lockForUpdate()
                ->findOrFail($accion->id);

            // Solo se pueden editar gestiones registradas.
            if (!in_array($gestion->estado, ['REGISTRADA', 'OBSERVADA'], true)) {
                throw ValidationException::withMessages([
                    'estado' => 'Solo se pueden editar gestiones registradas u observadas.',
                ]);
            }

            $huboRespuesta = (bool) $datos['hubo_respuesta'];

            // Actualizar únicamente los campos permitidos.
            $gestion->update([
                'hubo_respuesta' => $huboRespuesta,

                'respuesta' => $huboRespuesta
                    ? ($datos['respuesta'] ?? null)
                    : null,

                'resultado' => $datos['resultado'] ?? null,

                'descripcion' => $datos['descripcion'] ?? null,
                
                'estado' => 'REGISTRADA',
            ]);

            return $gestion->refresh();
        });
    }
}
