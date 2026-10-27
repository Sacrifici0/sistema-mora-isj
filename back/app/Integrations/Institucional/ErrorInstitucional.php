<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\ErrorSincronizacion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;
use Throwable;

/**
 * Traduce un fallo al consultar la API institucional a textos propios. Nunca
 * usa el cuerpo de la respuesta: solo el status (INT-09).
 */
final class ErrorInstitucional
{
    /** @return array{tipo: string, detalle: string, status: int, mensaje: string} */
    public static function describir(Throwable $e): array
    {
        if ($e instanceof RequestException) {
            return [
                'tipo' => ErrorSincronizacion::PAGINA,
                'detalle' => 'HTTP '.$e->response->status(),
                'status' => 502,
                'mensaje' => 'La API institucional respondió con error.',
            ];
        }

        // Timeout o DNS: no extiende RequestException ni RuntimeException.
        if ($e instanceof ConnectionException) {
            return [
                'tipo' => ErrorSincronizacion::CONEXION,
                'detalle' => 'Sin conexión con la API institucional',
                'status' => 504,
                'mensaje' => 'No se pudo conectar con la API institucional.',
            ];
        }

        // Los RuntimeException del cliente tienen mensajes propios (configuración faltante, tope de páginas).
        if ($e instanceof RuntimeException) {
            return [
                'tipo' => ErrorSincronizacion::CONEXION,
                'detalle' => $e->getMessage(),
                'status' => 503,
                'mensaje' => $e->getMessage(),
            ];
        }

        return [
            'tipo' => ErrorSincronizacion::CONEXION,
            'detalle' => 'Error inesperado al consultar la API institucional',
            'status' => 500,
            'mensaje' => 'Ocurrió un error inesperado al consultar la API institucional.',
        ];
    }
}
