<?php

declare(strict_types=1);

namespace App\Integrations\Institucional;

use App\Models\Fuente;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de solo lectura de la API institucional (Geo Tributo / SUCIVE), v2.0.0.
 *
 * NUNCA se loguea ni se propaga el cuerpo de una respuesta de error: la API
 * institucional tiene APP_DEBUG activo y sus 404/405 devuelven trazas con
 * rutas del servidor (docs/modelado/api-institucional.md, pendiente INT-09).
 * Solo se usan el status y el endpoint.
 */
class ClienteInstitucional
{
    /** Lectura exacta y paginada para persistir cobros; no usa el JSON convertido a float. */
    public function paginasCobros(string $origen, string $desde, string $hasta, int $cantidad = 100, array $filtros = [], ?\Closure $alCambiarTotal = null, bool $reintentarHttp = true): \Generator
    {
        $endpoint = match ($origen) {
            Fuente::GEO_TRIBUTO => 'facturas/canceladas',
            Fuente::SUCIVE => 'sucive/facturas/canceladas',
            default => throw new \InvalidArgumentException('Origen institucional no admitido.'),
        };
        yield from $this->paginasParaImportar($endpoint, [...$filtros, 'fecha_desde' => $desde, 'fecha_hasta' => $hasta], $cantidad, alCambiarTotal: $alCambiarTotal, reintentarHttp: $reintentarHttp);
    }

    /**
     * Conserva los decimales exactos y comprueba que la paginación esté completa.
     * Con $alCambiarTotal, un `meta.total` distinto entre páginas se informa y se
     * sigue hasta `has_more=false`; sin él, se aborta.
     */
    private function paginasParaImportar(string $endpoint, array $query, int $cantidad, ?\Closure $alConocerTotal = null, ?\Closure $alCambiarTotal = null, bool $conEvidencia = false, bool $reintentarHttp = true, ?\Closure $alMedirPagina = null): \Generator
    {
        if ($cantidad < 1 || $cantidad > 1000) {
            throw new \InvalidArgumentException('La cantidad por página debe estar entre 1 y 1000.');
        }
        $totalEsperado = null;
        for ($pagina = 1; $pagina <= self::MAXIMO_PAGINAS; $pagina++) {
            $peticion = $this->http()->withoutRedirecting();
            if (! $reintentarHttp) {
                $peticion->retry(1, 0);
            }
            $inicio = hrtime(true);
            try {
                $respuesta = $peticion->get($endpoint, [
                    ...$query,
                    'page' => $pagina, 'per_page' => $cantidad, 'include_total' => 'true',
                ])->throw();
            } finally {
                $alMedirPagina?->__invoke($pagina, round((hrtime(true) - $inicio) / 1e6, 1));
            }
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
            $cambioTotal = $totalEsperado !== null && $total !== $totalEsperado;
            if (($cambioTotal && $alCambiarTotal === null)
                || ($ultima !== $paginas && ! ($total === 0 && $ultima === 1))
                || $ultima > self::MAXIMO_PAGINAS
                || $meta['has_more'] !== ($pagina < $paginas)
                || count($datos['data']) !== min($cantidad, max(0, $total - ($pagina - 1) * $cantidad))) {
                throw new \UnexpectedValueException('La paginación institucional cambió o está incompleta.');
            }
            if ($cambioTotal) {
                $alCambiarTotal($totalEsperado, $total, $pagina);
            }
            $totalEsperado = $total;
            $alConocerTotal?->__invoke($total);
            yield $pagina => $conEvidencia
                ? ['filas' => $datos['data'], 'evidencias' => JsonInstitucional::filas($respuesta->body())]
                : $datos['data'];
            if (! $meta['has_more']) {
                return;
            }
        }
        throw new \UnexpectedValueException('Se alcanzó el límite de páginas institucionales.');
    }

    /** Todas las páginas de pendientes, sin acumular la respuesta completa en memoria. */
    public function pendientesParaImportar(string $origen, ?\Closure $alConocerTotal = null, int $porPagina = 1000, ?\Closure $alCambiarTotal = null): \Generator
    {
        $endpoint = match ($origen) {
            Fuente::GEO_TRIBUTO => 'facturas/pendientes',
            Fuente::SUCIVE => 'sucive/facturas/pendientes',
            default => throw new \InvalidArgumentException('Origen institucional no admitido.'),
        };
        // `facturas/pendientes` no admite filtro de fecha (OpenAPI): se filtra en el importador.
        yield from $this->paginasParaImportar($endpoint, [], $porPagina, $alConocerTotal, $alCambiarTotal, conEvidencia: true);
    }

    private function prefijoOrigen(string $origen): string
    {
        return match ($origen) {
            Fuente::GEO_TRIBUTO => '',
            Fuente::SUCIVE => 'sucive/',
        };
    }

    public function pendientesPorDocumento(string $tipo, string $documento, string $origen, ?\Closure $alMedirPagina = null): array
    {
        $endpoint = $this->prefijoOrigen($origen).match ($tipo) {
            'facturas' => 'facturas/pendientes',
            'convenios' => 'convenios/pendientes',
        };
        $campos = $tipo === 'facturas' ? ['CM', 'NUMERO_PADRON', 'CANT_FACT_VENC', 'DEUDA_DESDE', 'MATRICULA', 'PADTIPO'] : ['NUMERO_CONVENIO', 'CANT_CUOTAS_VENC', 'CANT_CUOTAS_CONVENIOS'];
        $permitidos = array_flip([...$campos, 'ULTIMO_VENCIMIENTO', 'IMPORTE_DEUDA']);
        $resultado = [];
        foreach ($this->paginasParaImportar($endpoint, ['documento' => $documento], 100, reintentarHttp: false, alMedirPagina: $alMedirPagina) as $filas) {
            foreach ($filas as $fila) {
                if (($fila['DOCUMENTO'] ?? null) !== $documento) {
                    throw new RuntimeException('La respuesta no corresponde al documento consultado.');
                }
                $resultado[] = ['origen' => $origen] + array_intersect_key($fila, $permitidos);
            }
        }
        return $resultado;
    }

    public function facturas(array $filtros, string $origen): array
    {
        $respuesta = $this->http()->retry(1)->timeout(15)->get($this->prefijoOrigen($origen).'facturas', $filtros)->throw();
        $datos = $respuesta->json('data');
        $total = $respuesta->json('meta.total');
        if (! is_array($datos) || ! array_is_list($datos) || ! is_int($total) || $total < 0) {
            throw new RuntimeException('Respuesta institucional de facturas inválida.');
        }

        return ['data' => $datos, 'meta' => ['total' => $total]];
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
     * Sonda de conectividad sobre pendientes con una sola fila.
     *
     * @return array{endpoint: string, registros: int}
     */
    public function probar(): array
    {
        $respuesta = $this->http()->get('facturas/pendientes', [
            'page' => 1,
            'per_page' => 1,
        ])->throw();

        return ['endpoint' => 'facturas/pendientes', 'registros' => (int) $respuesta->json('meta.total', 0)];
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
            // Corte de red, timeout o 502/503/504: hasta 3 intentos con espera creciente (1 s, 2 s).
            // 500 no: es un error de la aplicación institucional y repetirlo no lo resuelve.
            ->retry(3, fn (int $intento) => 1000 * $intento, fn ($e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && in_array($e->response->status(), [502, 503, 504], true)), throw: true)
            ->acceptJson();
    }
}
