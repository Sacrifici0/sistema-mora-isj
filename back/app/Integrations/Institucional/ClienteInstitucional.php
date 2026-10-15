<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de solo lectura de la API institucional (GeoPagos / GeoPat).
 *
 * NUNCA se loguea ni se propaga el cuerpo de una respuesta de error: la API
 * institucional tiene APP_DEBUG activo y sus 404/405 devuelven trazas con
 * rutas del servidor (docs/modelado/api-institucional.md, pendiente INT-09).
 * Solo se usan el status y el endpoint.
 */
class ClienteInstitucional
{
    /** @return array<int, array<string, mixed>> */
    public function get(string $endpoint, array $query = []): array
    {
        return $this->http()->get($endpoint, $query)->throw()->json('data', []);
    }

    /** Resumen de diagnóstico: nunca devuelve registros ni cuerpos de error (INT-09). */
    public function diagnosticar(string $endpoint, array $query = []): array
    {
        $respuesta = $this->http()->withoutRedirecting()->get($endpoint, $query)->throw();
        $filas = $respuesta->json('data');
        $valido = $respuesta->successful() && is_array($filas) && array_is_list($filas)
            && collect($filas)->every(fn ($fila) => is_array($fila));

        return [
            'status_http' => $respuesta->status(),
            'formato_valido' => $valido,
            'cantidad_registros' => $valido ? count($filas) : null,
        ];
    }

    /**
     * Sonda de conectividad. La API no tiene paginacion, asi que usa el unico
     * endpoint con parametros con una ventana de un dia: el resto devuelve el
     * volcado completo. fecha_hasta es exclusivo y debe ser posterior.
     *
     * @return array{endpoint: string, registros: int}
     */
    public function probar(): array
    {
        $filas = $this->get('facturas/canceladas', [
            'fecha_desde' => now()->subDay()->format('Y-m-d'),
            'fecha_hasta' => now()->format('Y-m-d'),
        ]);

        return ['endpoint' => 'facturas/canceladas', 'registros' => count($filas)];
    }

    private function http(): PendingRequest
    {
        $base = config('services.institucional.base_url');
        $usuario = config('services.institucional.usuario');
        $password = config('services.institucional.password');

        $faltan = collect([
            'INSTITUCIONAL_BASE_URL' => $base,
            'INSTITUCIONAL_USUARIO' => $usuario,
            'INSTITUCIONAL_PASSWORD' => $password,
        ])->filter(fn ($valor) => blank($valor))->keys();

        if ($faltan->isNotEmpty()) {
            throw new RuntimeException('La API institucional no está configurada: falta definir '.$faltan->implode(', ').' en back/.env.');
        }

        return Http::baseUrl($base.'/api/v1/utec')
            ->withBasicAuth($usuario, $password)
            ->connectTimeout(10)
            ->timeout(120)
            // 503 es caida de la base del lado institucional: se reintenta una vez. 500 no.
            ->retry(2, 500, fn ($e) => $e instanceof RequestException && $e->response->status() === 503, throw: true)
            ->acceptJson();
    }
}
