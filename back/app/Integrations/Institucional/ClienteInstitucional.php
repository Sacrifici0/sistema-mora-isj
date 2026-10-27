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
    /** Lectura exacta y paginada para persistir cobros; no usa el JSON convertido a float. */
    public function paginasCobros(string $origen, string $desde, string $hasta, int $cantidad = 100): \Generator
    {
        $endpoint = match ($origen) {
            'GeoPagos' => 'facturas/canceladas',
            'SUCIVE' => 'sucive/facturas/canceladas',
            default => throw new \InvalidArgumentException('Origen institucional no admitido.'),
        };
        if ($cantidad < 1 || $cantidad > 1000) {
            throw new \InvalidArgumentException('La cantidad por página debe estar entre 1 y 1000.');
        }
        $totalEsperado = null;
        for ($pagina = 1; $pagina <= self::MAXIMO_PAGINAS; $pagina++) {
            $respuesta = $this->http()->withoutRedirecting()->get($endpoint, [
                'fecha_desde' => $desde, 'fecha_hasta' => $hasta,
                'page' => $pagina, 'per_page' => $cantidad, 'include_total' => 'true',
            ])->throw();
            $json = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"|-?\d+(?:\.\d+)?(?:[eE][+\-]?\d+)?/s',
                fn ($token) => str_starts_with($token[0], '"') ? $token[0] : '"'.$token[0].'"', $respuesta->body());
            try {
                $datos = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new \UnexpectedValueException('La página institucional no contiene JSON válido.');
            }
            $meta = $datos['meta'] ?? [];
            $total = $meta['total'] ?? null;
            $ultima = $meta['last_page'] ?? null;
            if (! $respuesta->successful() || ! is_array($datos['data'] ?? null) || ! array_is_list($datos['data'])
                || ($meta['current_page'] ?? null) !== (string) $pagina
                || ($meta['per_page'] ?? null) !== (string) $cantidad
                || ! is_string($total) || ! ctype_digit($total) || strlen($total) > 9
                || ! is_string($ultima) || ! ctype_digit($ultima) || strlen($ultima) > 5
                || ! is_bool($meta['has_more'] ?? null)) {
                throw new \UnexpectedValueException('La página institucional tiene un formato inesperado.');
            }
            $total = (int) $total;
            $ultima = (int) $ultima;
            $paginas = (int) ceil($total / $cantidad);
            if (($totalEsperado !== null && $total !== $totalEsperado)
                || ($ultima !== $paginas && ! ($total === 0 && $ultima === 1))
                || $ultima > self::MAXIMO_PAGINAS
                || $meta['has_more'] !== ($pagina < $paginas)
                || count($datos['data']) !== min($cantidad, max(0, $total - ($pagina - 1) * $cantidad))) {
                throw new \UnexpectedValueException('La paginación institucional cambió o está incompleta.');
            }
            $totalEsperado = $total;
            yield $pagina => $datos['data'];
            if (! $meta['has_more']) {
                return;
            }
        }
        throw new \UnexpectedValueException('Se alcanzó el límite de páginas institucionales.');
    }

    /** Una sola página para la importación parcial. La validación de filas deja incidencias individuales. */
    public function pendientesParaImportar(string $origen): array
    {
        $endpoint = match ($origen) {
            'GeoPagos' => 'facturas/pendientes',
            'SUCIVE' => 'sucive/facturas/pendientes',
            default => throw new \InvalidArgumentException('Origen institucional no admitido.'),
        };
        $respuesta = $this->http()->withoutRedirecting()->get($endpoint, [
            'page' => 1, 'per_page' => 100, 'include_total' => 'true',
        ])->throw();
        // Tokenizar números JSON sin tocar cadenas: evita pasar decimales por float.
        // Las representaciones numéricas se conservan como texto exacto en la observación.
        $json = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"|-?\d+(?:\.\d+)?(?:[eE][+\-]?\d+)?/s',
            fn ($token) => str_starts_with($token[0], '"') ? $token[0] : '"'.$token[0].'"', $respuesta->body());
        try {
            $datos = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \UnexpectedValueException('La página institucional no contiene JSON válido.');
        }
        $meta = $datos['meta'] ?? [];
        if (! $respuesta->successful() || ! is_array($datos['data'] ?? null)
            || ! array_is_list($datos['data']) || count($datos['data']) > 100
            || ($meta['current_page'] ?? null) !== '1' || ($meta['per_page'] ?? null) !== '100'
            || ! is_string($meta['total'] ?? null) || ! ctype_digit($meta['total'])
            || ! is_string($meta['last_page'] ?? null) || ! ctype_digit($meta['last_page'])
            || ! is_bool($meta['has_more'] ?? null)) {
            throw new \UnexpectedValueException('La página institucional tiene un formato inesperado.');
        }

        return $datos['data'];
    }

    /** Consulta interactiva: conserva una página y sus metadatos, sin persistirla. */
    public function paginaConsulta(string $origen, string $consulta, array $query): array
    {
        $endpoint = match ([$origen, $consulta]) {
            ['GeoPagos', 'contribuyentes'] => 'contribuyentes-geopagos',
            ['SUCIVE', 'contribuyentes'] => 'sucive/contribuyentes',
            ['GeoPagos', 'pendientes'] => 'facturas/pendientes',
            ['SUCIVE', 'pendientes'] => 'sucive/facturas/pendientes',
            ['GeoPagos', 'canceladas'] => 'facturas/canceladas',
            ['SUCIVE', 'canceladas'] => 'sucive/facturas/canceladas',
            default => throw new \InvalidArgumentException('Consulta institucional no admitida.'),
        };
        $pagina = (int) ($query['page'] ?? 1);
        $cantidad = (int) ($query['per_page'] ?? 25);
        $respuesta = $this->http()->withoutRedirecting()->get($endpoint, [
            ...$query, 'page' => $pagina, 'per_page' => $cantidad, 'include_total' => 'true',
        ])->throw();
        $datos = $respuesta->json('data');
        $meta = $respuesta->json('meta');
        $valido = $respuesta->successful() && is_array($datos) && array_is_list($datos)
            && count($datos) <= $cantidad && is_array($meta)
            && is_int($meta['total'] ?? null) && $meta['total'] >= 0
            && ($meta['current_page'] ?? null) === $pagina
            && ($meta['per_page'] ?? null) === $cantidad
            && is_int($meta['last_page'] ?? null) && $meta['last_page'] >= 0
            && is_bool($meta['has_more'] ?? null);
        if ($valido) {
            foreach ($datos as $fila) {
                if (! is_array($fila) || ! isset($fila['CM'])
                    || (! is_int($fila['CM']) && ! (is_string($fila['CM']) && ctype_digit($fila['CM'])))
                    || collect($fila)->contains(fn ($valor) => ! is_scalar($valor) && $valor !== null)) {
                    $valido = false;
                    break;
                }
                if ($consulta !== 'contribuyentes') {
                    $campoImporte = $consulta === 'pendientes' ? 'IMPORTE_DEUDA' : 'IMPORTE_TOTAL';
                    $importe = $fila[$campoImporte] ?? null;
                    if (! array_key_exists($campoImporte, $fila)
                        || ($importe !== null && (! is_string($importe) && ! is_int($importe) && ! is_float($importe)))
                        || ($importe !== null && ! preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', (string) $importe))) {
                        $valido = false;
                        break;
                    }
                }
                if ($consulta === 'canceladas'
                    && (! isset($fila['NUMERO_COBRO'], $fila['FECHA_COBRO'])
                        || (! is_int($fila['NUMERO_COBRO']) && ! (is_string($fila['NUMERO_COBRO']) && ctype_digit($fila['NUMERO_COBRO'])))
                        || ! is_string($fila['FECHA_COBRO'])
                        || ! preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $fila['FECHA_COBRO']))) {
                    $valido = false;
                    break;
                }
            }
        }
        if (! $valido) {
            throw new \UnexpectedValueException('El servicio institucional respondió con una página de formato inesperado.');
        }

        return ['data' => $datos, 'meta' => $meta];
    }

    /** Tope de seguridad: con 1000 por pagina cubre diez millones de registros. */
    private const MAXIMO_PAGINAS = 10_000;

    /** @return array<int, array<string, mixed>> */
    public function get(string $endpoint, array $query = []): array
    {
        return $this->http()->get($endpoint, $query)->throw()->json('data', []);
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

        throw new RuntimeException('La API institucional devolvió más de '.self::MAXIMO_PAGINAS." páginas en {$endpoint}.");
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
