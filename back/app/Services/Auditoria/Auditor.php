<?php

declare(strict_types=1);

namespace App\Services\Auditoria;

use App\Models\Auditoria;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Registra operaciones en la bitácora de auditoría (GM-35, SEG-AUD-01).
 * La tabla es append-only: solo se inserta. Registra cambios de datos y de
 * configuración, validaciones y cortes; no sesiones ni sincronizaciones, que
 * quedan en sus propias tablas.
 */
class Auditor
{
    public const CREAR = 'CREAR';

    public const ACTUALIZAR = 'ACTUALIZAR';

    public const ELIMINAR = 'ELIMINAR';

    public const EJECUTAR = 'EJECUTAR';

    public const VALIDAR = 'VALIDAR';

    public const OBSERVAR = 'OBSERVAR';

    /** Se registraban antes: sus filas siguen en la tabla, pero no se listan. */
    public const OPERACIONES_RETIRADAS = ['INICIAR_SESION', 'CERRAR_SESION', 'SINCRONIZAR'];

    public const EXITOSA = 'EXITOSA';

    public const FALLIDA = 'FALLIDA';

    private const CLAVES_SENSIBLES = ['password', 'remember_token', 'token', 'access_token', 'refresh_token'];

    public function registrar(
        string $tipoOperacion,
        string $entidad,
        ?int $entidadId = null,
        ?array $antes = null,
        ?array $despues = null,
        string $resultado = self::EXITOSA,
        ?string $accion = null,
        ?int $userId = null,
        bool $sistema = false
    ): Auditoria {
        if ($userId === null && ! $sistema) {
            $userId = Auth::id();
        }

        $fuente = $sistema || (App::runningInConsole() && ! App::runningUnitTests()) ? 'SISTEMA' : 'WEB';

        $valoresAntes = $this->limpiar($antes);
        $valoresDespues = $this->limpiar($despues);

        return Auditoria::create([
            'user_id' => $userId,
            'fecha_hora' => now(),
            'tipo_operacion' => $tipoOperacion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'accion' => $accion,
            'resultado' => $resultado,
            'valores_antes' => $valoresAntes,
            'valores_despues' => $valoresDespues,
            'fuente' => $fuente,
        ]);
    }

    private function limpiar(?array $valores): ?array
    {
        if ($valores === null) {
            return null;
        }

        $result = [];
        foreach ($valores as $key => $value) {
            // Las listas tienen claves enteras: no hay nada sensible que filtrar ahí.
            if (is_string($key) && $this->esSensible($key)) {
                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->limpiar($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function esSensible(string $clave): bool
    {
        $clave = Str::lower($clave);

        return in_array($clave, self::CLAVES_SENSIBLES, true)
            || str_ends_with($clave, '_secret')
            || str_ends_with($clave, '_token');
    }
}
