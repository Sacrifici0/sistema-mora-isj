<?php

namespace App\Services\Gestiones;

use App\Models\Accion;
use App\Models\Canal;
use App\Models\Deuda;
use App\Services\Acciones\AccionesDisponiblesService;
use App\Services\Auditoria\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarGestionService
{
    public function __construct(
        private readonly AccionesDisponiblesService $disponibles,
        private readonly Auditor $auditor,
    ) {}

    public function registrar(array $datos, int $usuarioId): Accion
    {
        return DB::transaction(function () use ($datos, $usuarioId) {

            // 1. Obtener la deuda.
            $deuda = Deuda::lockForUpdate()->findOrFail($datos['deuda_id']);
            if ($deuda->estado === 'pagada') {
                throw ValidationException::withMessages(['deuda_id' => 'No se pueden registrar nuevas gestiones sobre una deuda pagada.']);
            }

            // 2. Consultar las acciones habilitadas según el segmento de mora.
            $disponibilidad = $this->disponibles->para($deuda);

            $tipoAccionId = (int) $datos['tipo_accion_id'];

            // El canal puede ser null si la acción no exige uno.
            $canalId = isset($datos['canal_id'])
                ? (int) $datos['canal_id']
                : null;

            // 3. Verificar que la acción esté habilitada para esta deuda
            // y que el canal coincida con su configuración.
            $habilitada = collect($disponibilidad['acciones'])
                ->contains(function ($accion) use ($tipoAccionId, $canalId) {

                    if ((int) $accion['tipo_accion_id'] !== $tipoAccionId) {
                        return false;
                    }

                    // Si la configuración no exige un canal,
                    // permite cualquier canal activo o ninguno.
                    if ($accion['canal'] === null) {
                        return true;
                    }

                    // Si exige un canal, debe coincidir.
                    return $canalId !== null
                        && (int) $accion['canal']['id'] === $canalId;
                });

            if (! $habilitada) {
                throw ValidationException::withMessages([
                    'tipo_accion_id' => 'La acción no está habilitada para esta deuda y canal.',
                ]);
            }

            // 4. Si se seleccionó un canal, verificar que esté activo.
            if ($canalId !== null) {
                $canalActivo = Canal::query()
                    ->whereKey($canalId)
                    ->where('activo', true)
                    ->exists();

                if (! $canalActivo) {
                    throw ValidationException::withMessages([
                        'canal_id' => 'El canal seleccionado no está activo.',
                    ]);
                }
            }

            // 5. Crear la gestión.
            $gestion = Accion::create([
                'deuda_id' => $deuda->id,
                'tipo_accion_id' => $tipoAccionId,
                'canal_id' => $canalId,
                'user_id' => $usuarioId,
                'fecha_hora' => now(),
                'estado' => 'REGISTRADA',
                'hubo_respuesta' => (bool) $datos['hubo_respuesta'],
                'respuesta' => $datos['hubo_respuesta']
                    ? ($datos['respuesta'] ?? null)
                    : null,
                'resultado' => null,
                'descripcion' => $datos['descripcion'] ?? null,
            ]);

            // 6. Registrar la operación en auditoría.
            $this->auditor->registrar(
                tipoOperacion: Auditor::CREAR,
                entidad: 'Accion',
                entidadId: $gestion->id,
                despues: $gestion->getAttributes(),
                accion: 'REGISTRAR_GESTION',
                userId: $usuarioId,
            );

            // 7. Devolver la gestión creada.
            return $gestion;
        });
    }
}
