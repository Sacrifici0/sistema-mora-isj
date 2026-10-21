<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de solo lectura de la API institucional (GeoPagos / SUCIVE), v2.0.0.
 *
 * NUNCA se loguea ni se propaga el cuerpo de una respuesta de error: la API
 * institucional tiene APP_DEBUG activo y sus 404/405 devuelven trazas con
 * rutas del servidor (docs/modelado/api-institucional.md, pendiente INT-09).
 * Solo se usan el status y el endpoint.
 */
class ClienteInstitucional
{
    /** Tope de seguridad: con 1000 por pagina cubre diez millones de registros. */
    private const MAXIMO_PAGINAS = 10_000;

    /** @return array<int, array<string, mixed>> */
    public function get(string $endpoint, array $query = []): array
    {
        return $this->http()->get($endpoint, $query)->throw()->json('data', []);
    }

    /**
     * Resumen de diagnóstico: nunca devuelve registros ni cuerpos de error (INT-09).
     * Pide una sola fila y toma el total de meta.total, para no traer el volcado
     * completo (era lo que agotaba el tiempo de espera).
     */
    public function diagnosticar(string $endpoint, array $query = []): array
    {
        $respuesta = $this->http()->withoutRedirecting()
            ->get($endpoint, [...$query, 'page' => 1, 'per_page' => 1])->throw();
        $filas = $respuesta->json('data');
        $total = $respuesta->json('meta.total');
        $valido = $respuesta->successful() && is_array($filas) && array_is_list($filas)
            && collect($filas)->every(fn ($fila) => is_array($fila)) && is_int($total);

        return [
            'status_http' => $respuesta->status(),
            'formato_valido' => $valido,
            'cantidad_registros' => $valido ? $total : null,
        ];
    }

    /**
     * Recorre un endpoint página por página mientras meta.has_more sea true.
     * include_total=0 evita que el servicio cuente el total en cada página.
     *
     * @return \Generator<int, array<int, array<string, mixed>>>
     */
    public function paginas(string $endpoint, array $query = [], int $porPagina = 1000): \Generator
    {
        for ($pagina = 1; $pagina <= self::MAXIMO_PAGINAS; $pagina++) {
            $respuesta = $this->http()->get($endpoint, [
                ...$query,
                'page' => $pagina,
                'per_page' => $porPagina,
                'include_total' => 0,
            ])->throw();

            yield $respuesta->json('data', []);

            if ($respuesta->json('meta.has_more') !== true) {
                return;
            }
        }

        throw new RuntimeException("La API institucional devolvió más de ".self::MAXIMO_PAGINAS." páginas en {$endpoint}.");
    }

    /**
     * Sonda de conectividad: facturas/canceladas con ventana de un día y una
     * sola fila; la cantidad sale de meta.total. fecha_hasta es exclusivo.
     *
     * @return array{endpoint: string, registros: int}
     */
    public function probar(): array
    {
        $respuesta = $this->http()->get('facturas/canceladas', [
            'fecha_desde' => now()->subDay()->format('Y-m-d'),
            'fecha_hasta' => now()->format('Y-m-d'),
            'page' => 1,
            'per_page' => 1,
        ])->throw();

        return ['endpoint' => 'facturas/canceladas', 'registros' => (int) $respuesta->json('meta.total', 0)];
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
